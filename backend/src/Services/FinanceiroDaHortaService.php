<?php
namespace App\Services;

use App\Exceptions\AcessoNegadoException;
use App\Exceptions\DadoInvalidoException;
use App\Exceptions\RecursoNaoEncontradoException;
use App\Models\FinanceiroDaHortaModel;
use App\Repositories\CategoriaFinanceiraRepository;
use App\Repositories\FinanceiroDaHortaRepository;
use Respect\Validation\Validator as v;
use Illuminate\Database\Eloquent\Collection;
use Ramsey\Uuid\Uuid;

/**
 * Caixa da horta (entradas e saídas), isolado no escopo da horta:
 * - admin_horta_geral: lança, edita e exclui no caixa da própria horta.
 * - canteirista: consulta o caixa da própria horta (gestão à vista).
 * - admin_associacao_geral: consulta o caixa das hortas da associação, sem editar.
 * - admin_plataforma: consulta (suporte).
 * Entradas geradas pelo pagamento de mensalidade (pagamento_uuid) só mudam pelo pagamento/estorno.
 */
class FinanceiroDaHortaService
{
    public const TIPO_ENTRADA = 1;
    public const TIPO_SAIDA = 2;
    // categorias_financeiras.tipo: 1 = receita, 2 = despesa, 3 = serve para os dois
    private const CATEGORIA_AMBOS = 3;
    private const NOME_CATEGORIA_MENSALIDADES = 'Mensalidades';

    // Campos que o cliente não escolhe
    private const PROTEGIDOS = [
        'uuid', 'horta_uuid', 'pagamento_uuid', 'excluido',
        'usuario_criador_uuid', 'usuario_alterador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao',
    ];

    public function __construct(
        protected FinanceiroDaHortaRepository $financeiroDaHortaRepository,
        protected CategoriaFinanceiraRepository $categoriaFinanceiraRepository,
        protected HortaService $hortaService,
        protected CargoService $cargoService
    ) {}

    public function findAllWhere(array $payloadUsuarioLogado): Collection
    {
        switch ($this->getCargoSlug($payloadUsuarioLogado)) {
            case 'admin_plataforma':
                return $this->financeiroDaHortaRepository->findAllWhere(['excluido' => 0]);

            case 'admin_associacao_geral':
                $hortasUuids = $this->hortaService->findAllWhere([], $payloadUsuarioLogado)->pluck('uuid')->toArray();
                return $this->financeiroDaHortaRepository->findAllDasHortas($hortasUuids);

            case 'admin_horta_geral':
            case 'canteirista':
                return $this->financeiroDaHortaRepository->findByHortaUuid($this->hortaDoUsuario($payloadUsuarioLogado));

            default:
                throw new AcessoNegadoException('Você não tem permissão para ver o caixa da horta');
        }
    }

    public function findByUuid(string $uuid, array $payloadUsuarioLogado): FinanceiroDaHortaModel
    {
        $financeiro = $this->buscarAtivo($uuid);
        $this->assertPodeVer($financeiro->horta_uuid, $payloadUsuarioLogado);
        return $financeiro;
    }

    public function findByHortaUuid(string $hortaUuid, array $payloadUsuarioLogado): Collection
    {
        $this->assertPodeVer($hortaUuid, $payloadUsuarioLogado);
        return $this->financeiroDaHortaRepository->findByHortaUuid($hortaUuid);
    }

    public function create(array $data, array $payloadUsuarioLogado): FinanceiroDaHortaModel
    {
        $hortaUuid = $this->assertPodeLancar($payloadUsuarioLogado);
        if (!empty($data['horta_uuid']) && $data['horta_uuid'] !== $hortaUuid) {
            throw new AcessoNegadoException('Você só pode lançar no caixa da sua própria horta');
        }

        $data = $this->normalizar($data);
        $this->validar($data, true);
        $this->validarCategoria($data['categoria_uuid'] ?? null, (int) $data['tipo'], $hortaUuid);

        foreach (self::PROTEGIDOS as $campo) unset($data[$campo]);
        $data['uuid'] = Uuid::uuid1()->toString();
        $data['horta_uuid'] = $hortaUuid;
        $data['excluido'] = 0;
        $data['usuario_criador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];
        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return $this->financeiroDaHortaRepository->create($data);
    }

    public function update(string $uuid, array $data, array $payloadUsuarioLogado): FinanceiroDaHortaModel
    {
        $financeiro = $this->buscarParaAlterar($uuid, $payloadUsuarioLogado);

        $data = $this->normalizar($data);
        $this->validar($data, false);
        $tipo = (int) ($data['tipo'] ?? $financeiro->tipo);
        $categoria = array_key_exists('categoria_uuid', $data) ? $data['categoria_uuid'] : $financeiro->categoria_uuid;
        $this->validarCategoria($categoria, $tipo, $financeiro->horta_uuid);

        foreach (self::PROTEGIDOS as $campo) unset($data[$campo]);
        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return $this->financeiroDaHortaRepository->update($financeiro, $data);
    }

    public function delete(string $uuid, array $payloadUsuarioLogado): bool
    {
        $financeiro = $this->buscarParaAlterar($uuid, $payloadUsuarioLogado);

        return $this->financeiroDaHortaRepository->delete($financeiro, [
            'excluido' => 1,
            'usuario_alterador_uuid' => $payloadUsuarioLogado['usuario_uuid'],
        ]);
    }

    /**
     * Entrada automática no caixa da horta quando o pagamento de uma mensalidade é registrado.
     * Chamado pelo PagamentoService, que já conferiu a permissão (dentro da mesma transação).
     */
    public function registrarEntradaDeMensalidade(
        string $hortaUuid,
        string $pagamentoUuid,
        int $valorEmCentavos,
        string $dataDoLancamento,
        string $descricao,
        string $usuarioUuid
    ): FinanceiroDaHortaModel {
        return $this->financeiroDaHortaRepository->create([
            'uuid' => Uuid::uuid1()->toString(),
            'tipo' => self::TIPO_ENTRADA,
            'valor_em_centavos' => $valorEmCentavos,
            'descricao_do_lancamento' => $descricao,
            'categoria_uuid' => $this->categoriaDeMensalidades($hortaUuid, $usuarioUuid),
            'data_do_lancamento' => $dataDoLancamento,
            'horta_uuid' => $hortaUuid,
            'pagamento_uuid' => $pagamentoUuid,
            'excluido' => 0,
            'usuario_criador_uuid' => $usuarioUuid,
            'usuario_alterador_uuid' => $usuarioUuid,
        ]);
    }

    /** Estorno do pagamento: a entrada que ele gerou sai do caixa. */
    public function estornarEntradaDePagamento(string $pagamentoUuid, string $usuarioUuid): void
    {
        $financeiro = $this->financeiroDaHortaRepository->findAtivoPorPagamento($pagamentoUuid);
        if ($financeiro) {
            $this->financeiroDaHortaRepository->delete($financeiro, [
                'excluido' => 1,
                'usuario_alterador_uuid' => $usuarioUuid,
            ]);
        }
    }

    private function categoriaDeMensalidades(string $hortaUuid, string $usuarioUuid): string
    {
        $categoria = $this->categoriaFinanceiraRepository->findByHortaUuid($hortaUuid)
            ->first(fn($c) => in_array((int) $c->tipo, [self::TIPO_ENTRADA, self::CATEGORIA_AMBOS], true)
                && mb_strtolower(trim($c->nome)) === mb_strtolower(self::NOME_CATEGORIA_MENSALIDADES));
        if ($categoria) return $categoria->uuid;

        return $this->categoriaFinanceiraRepository->create([
            'uuid' => Uuid::uuid1()->toString(),
            'nome' => self::NOME_CATEGORIA_MENSALIDADES,
            'descricao' => 'Mensalidades pagas pelos canteiristas (lançadas automaticamente)',
            'tipo' => self::TIPO_ENTRADA,
            'cor' => '#2E7D32',
            'horta_uuid' => $hortaUuid,
            'excluido' => 0,
            'usuario_criador_uuid' => $usuarioUuid,
            'usuario_alterador_uuid' => $usuarioUuid,
        ])->uuid;
    }

    private function buscarAtivo(string $uuid): FinanceiroDaHortaModel
    {
        $financeiro = $this->financeiroDaHortaRepository->findByUuid($uuid);
        if (!$financeiro || $financeiro->excluido) {
            throw new RecursoNaoEncontradoException('Lançamento do caixa da horta não encontrado');
        }
        return $financeiro;
    }

    private function buscarParaAlterar(string $uuid, array $payloadUsuarioLogado): FinanceiroDaHortaModel
    {
        $hortaUuid = $this->assertPodeLancar($payloadUsuarioLogado);
        $financeiro = $this->buscarAtivo($uuid);
        if ($financeiro->horta_uuid !== $hortaUuid) {
            throw new AcessoNegadoException('Você só pode alterar lançamentos do caixa da sua própria horta');
        }
        if ($financeiro->pagamento_uuid) {
            throw new DadoInvalidoException('Este lançamento veio do pagamento de uma mensalidade. Para desfazer, estorne o pagamento.');
        }
        return $financeiro;
    }

    // Só o admin da horta movimenta o caixa da horta; devolve a horta dele
    private function assertPodeLancar(array $payloadUsuarioLogado): string
    {
        if ($this->getCargoSlug($payloadUsuarioLogado) !== 'admin_horta_geral') {
            throw new AcessoNegadoException('Só o administrador da horta pode movimentar o caixa da horta');
        }
        return $this->hortaDoUsuario($payloadUsuarioLogado);
    }

    private function assertPodeVer(string $hortaUuid, array $payloadUsuarioLogado): void
    {
        switch ($this->getCargoSlug($payloadUsuarioLogado)) {
            case 'admin_plataforma':
                return;

            case 'admin_associacao_geral':
                $horta = $this->hortaService->findByUuidForValidation($hortaUuid);
                if ($horta && !$horta->excluido && $horta->associacao_vinculada_uuid === $payloadUsuarioLogado['associacao_uuid']) {
                    return;
                }
                break;

            case 'admin_horta_geral':
            case 'canteirista':
                if ($hortaUuid === $this->hortaDoUsuario($payloadUsuarioLogado)) {
                    return;
                }
                break;
        }
        throw new AcessoNegadoException('Você não tem permissão para ver o caixa desta horta');
    }

    private function hortaDoUsuario(array $payloadUsuarioLogado): string
    {
        if (empty($payloadUsuarioLogado['horta_uuid'])) {
            throw new AcessoNegadoException('Seu usuário não está vinculado a uma horta');
        }
        return $payloadUsuarioLogado['horta_uuid'];
    }

    // Campos opcionais vindos vazios do formulário viram null (categoria vazia quebraria a FK)
    private function normalizar(array $data): array
    {
        foreach (['categoria_uuid', 'url_anexo'] as $campo) {
            if (array_key_exists($campo, $data) && is_string($data[$campo]) && trim($data[$campo]) === '') {
                $data[$campo] = null;
            }
        }
        if (isset($data['descricao_do_lancamento']) && is_string($data['descricao_do_lancamento'])) {
            $data['descricao_do_lancamento'] = trim($data['descricao_do_lancamento']);
        }
        return $data;
    }

    private function validar(array $data, bool $obrigatorio): void
    {
        v::key('tipo', v::intType()->in([self::TIPO_ENTRADA, self::TIPO_SAIDA]), $obrigatorio)
          ->key('valor_em_centavos', v::intType()->min(1), $obrigatorio)
          ->key('descricao_do_lancamento', v::stringType()->notEmpty(), $obrigatorio)
          ->key('categoria_uuid', v::optional(v::uuid()), false)
          ->key('url_anexo', v::optional(v::url()), false)
          ->key('data_do_lancamento', v::date('Y-m-d'), $obrigatorio)
          ->check($data);
    }

    // A categoria tem de ser da mesma horta e combinar com o tipo (receita para entrada, despesa para saída)
    private function validarCategoria(?string $categoriaUuid, int $tipo, string $hortaUuid): void
    {
        if (empty($categoriaUuid)) return;

        $categoria = $this->categoriaFinanceiraRepository->findByUuid($categoriaUuid);
        if (!$categoria || $categoria->excluido || $categoria->horta_uuid !== $hortaUuid) {
            throw new DadoInvalidoException('Categoria não encontrada no caixa desta horta');
        }
        if ((int) $categoria->tipo !== self::CATEGORIA_AMBOS && (int) $categoria->tipo !== $tipo) {
            throw new DadoInvalidoException($tipo === self::TIPO_ENTRADA
                ? 'Escolha uma categoria de entrada (receita)'
                : 'Escolha uma categoria de saída (despesa)');
        }
    }

    private function getCargoSlug(array $payloadUsuarioLogado): string
    {
        return $payloadUsuarioLogado['cargo_slug']
            ?? $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid'])->slug;
    }
}

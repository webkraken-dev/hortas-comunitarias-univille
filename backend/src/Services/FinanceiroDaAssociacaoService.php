<?php
namespace App\Services;

use App\Exceptions\AcessoNegadoException;
use App\Exceptions\DadoInvalidoException;
use App\Exceptions\RecursoNaoEncontradoException;
use App\Models\FinanceiroDaAssociacaoModel;
use App\Repositories\CategoriaFinanceiraRepository;
use App\Repositories\FinanceiroDaAssociacaoRepository;
use Respect\Validation\Validator as v;
use Illuminate\Database\Eloquent\Collection;
use Ramsey\Uuid\Uuid;

/**
 * Caixa da associação (entradas e saídas), isolado no escopo da associação:
 * - admin_associacao_geral: vê, lança, edita e exclui no caixa da própria associação.
 * - admin_plataforma: consulta (suporte).
 * - admin_horta_geral e canteirista NÃO veem o caixa da associação.
 */
class FinanceiroDaAssociacaoService
{
    public const TIPO_ENTRADA = 1;
    public const TIPO_SAIDA = 2;
    // categorias_financeiras.tipo: 1 = receita, 2 = despesa, 3 = serve para os dois
    private const CATEGORIA_AMBOS = 3;

    // Campos que o cliente não escolhe
    private const PROTEGIDOS = [
        'uuid', 'associacao_uuid', 'excluido',
        'usuario_criador_uuid', 'usuario_alterador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao',
    ];

    public function __construct(
        protected FinanceiroDaAssociacaoRepository $financeiroDaAssociacaoRepository,
        protected CategoriaFinanceiraRepository $categoriaFinanceiraRepository,
        protected MensalidadeDaAssociacaoService $mensalidadeDaAssociacaoService,
        protected CargoService $cargoService
    ) {}

    public function findAllWhere(array $payloadUsuarioLogado): Collection
    {
        switch ($this->getCargoSlug($payloadUsuarioLogado)) {
            case 'admin_plataforma':
                return $this->financeiroDaAssociacaoRepository->findAllWhere(['excluido' => 0]);

            case 'admin_associacao_geral':
                return $this->financeiroDaAssociacaoRepository->findByAssociacaoUuid($this->associacaoDoUsuario($payloadUsuarioLogado));

            default:
                throw new AcessoNegadoException('O caixa da associação é visível apenas para a associação');
        }
    }

    public function findByUuid(string $uuid, array $payloadUsuarioLogado): FinanceiroDaAssociacaoModel
    {
        $financeiro = $this->buscarAtivo($uuid);
        $this->assertPodeVer($financeiro->associacao_uuid, $payloadUsuarioLogado);
        return $financeiro;
    }

    public function findByAssociacaoUuid(string $associacaoUuid, array $payloadUsuarioLogado): Collection
    {
        $this->assertPodeVer($associacaoUuid, $payloadUsuarioLogado);
        return $this->financeiroDaAssociacaoRepository->findByAssociacaoUuid($associacaoUuid);
    }

    public function create(array $data, array $payloadUsuarioLogado): FinanceiroDaAssociacaoModel
    {
        $associacaoUuid = $this->assertPodeLancar($payloadUsuarioLogado);
        if (!empty($data['associacao_uuid']) && $data['associacao_uuid'] !== $associacaoUuid) {
            throw new AcessoNegadoException('Você só pode lançar no caixa da sua própria associação');
        }

        $data = $this->normalizar($data);
        $this->validar($data, true);
        $this->validarCategoria($data['categoria_uuid'] ?? null, (int) $data['tipo'], $associacaoUuid);
        if (!empty($data['mensalidade_uuid'])) {
            $this->mensalidadeDaAssociacaoService->findByUuid($data['mensalidade_uuid'], $payloadUsuarioLogado);
        }

        foreach (self::PROTEGIDOS as $campo) unset($data[$campo]);
        $data['uuid'] = Uuid::uuid1()->toString();
        $data['associacao_uuid'] = $associacaoUuid;
        $data['excluido'] = 0;
        $data['usuario_criador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];
        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return $this->financeiroDaAssociacaoRepository->create($data);
    }

    public function update(string $uuid, array $data, array $payloadUsuarioLogado): FinanceiroDaAssociacaoModel
    {
        $financeiro = $this->buscarParaAlterar($uuid, $payloadUsuarioLogado);

        $data = $this->normalizar($data);
        $this->validar($data, false);
        $tipo = (int) ($data['tipo'] ?? $financeiro->tipo);
        $categoria = array_key_exists('categoria_uuid', $data) ? $data['categoria_uuid'] : $financeiro->categoria_uuid;
        $this->validarCategoria($categoria, $tipo, $financeiro->associacao_uuid);
        if (!empty($data['mensalidade_uuid'])) {
            $this->mensalidadeDaAssociacaoService->findByUuid($data['mensalidade_uuid'], $payloadUsuarioLogado);
        }

        foreach (self::PROTEGIDOS as $campo) unset($data[$campo]);
        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return $this->financeiroDaAssociacaoRepository->update($financeiro, $data);
    }

    public function delete(string $uuid, array $payloadUsuarioLogado): bool
    {
        $financeiro = $this->buscarParaAlterar($uuid, $payloadUsuarioLogado);

        return $this->financeiroDaAssociacaoRepository->delete($financeiro, [
            'excluido' => 1,
            'usuario_alterador_uuid' => $payloadUsuarioLogado['usuario_uuid'],
        ]);
    }

    private function buscarAtivo(string $uuid): FinanceiroDaAssociacaoModel
    {
        $financeiro = $this->financeiroDaAssociacaoRepository->findByUuid($uuid);
        if (!$financeiro || $financeiro->excluido) {
            throw new RecursoNaoEncontradoException('Lançamento do caixa da associação não encontrado');
        }
        return $financeiro;
    }

    private function buscarParaAlterar(string $uuid, array $payloadUsuarioLogado): FinanceiroDaAssociacaoModel
    {
        $associacaoUuid = $this->assertPodeLancar($payloadUsuarioLogado);
        $financeiro = $this->buscarAtivo($uuid);
        if ($financeiro->associacao_uuid !== $associacaoUuid) {
            throw new AcessoNegadoException('Você só pode alterar lançamentos do caixa da sua própria associação');
        }
        return $financeiro;
    }

    // Só o admin da associação movimenta o caixa da associação; devolve a associação dele
    private function assertPodeLancar(array $payloadUsuarioLogado): string
    {
        if ($this->getCargoSlug($payloadUsuarioLogado) !== 'admin_associacao_geral') {
            throw new AcessoNegadoException('Só o administrador da associação pode movimentar o caixa da associação');
        }
        return $this->associacaoDoUsuario($payloadUsuarioLogado);
    }

    private function assertPodeVer(string $associacaoUuid, array $payloadUsuarioLogado): void
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        if ($cargo === 'admin_plataforma') return;
        if ($cargo === 'admin_associacao_geral' && $associacaoUuid === $this->associacaoDoUsuario($payloadUsuarioLogado)) return;
        throw new AcessoNegadoException('O caixa da associação é visível apenas para a associação');
    }

    private function associacaoDoUsuario(array $payloadUsuarioLogado): string
    {
        if (empty($payloadUsuarioLogado['associacao_uuid'])) {
            throw new AcessoNegadoException('Seu usuário não está vinculado a uma associação');
        }
        return $payloadUsuarioLogado['associacao_uuid'];
    }

    // Campos opcionais vindos vazios do formulário viram null (categoria vazia quebraria a FK)
    private function normalizar(array $data): array
    {
        foreach (['categoria_uuid', 'url_anexo', 'mensalidade_uuid'] as $campo) {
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
          ->key('mensalidade_uuid', v::optional(v::uuid()), false)
          ->check($data);
    }

    // A categoria tem de ser da associação (não de uma horta) e combinar com o tipo
    private function validarCategoria(?string $categoriaUuid, int $tipo, string $associacaoUuid): void
    {
        if (empty($categoriaUuid)) return;

        $categoria = $this->categoriaFinanceiraRepository->findByUuid($categoriaUuid);
        if (!$categoria || $categoria->excluido || $categoria->associacao_uuid !== $associacaoUuid || !empty($categoria->horta_uuid)) {
            throw new DadoInvalidoException('Categoria não encontrada no caixa desta associação');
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

<?php

namespace App\Services;

use App\Exceptions\AcessoNegadoException;
use App\Models\CanteiristaModel;
use App\Repositories\CanteiroRepository;
use App\Repositories\CanteiristaRepository;
use App\Repositories\CargoRepository;
use App\Repositories\HortaRepository;
use App\Repositories\MensalidadeDaAssociacaoRepository;
use Illuminate\Database\Capsule\Manager as DB;
use Exception;
use Ramsey\Uuid\Nonstandard\Uuid;

/**
 * Quem pode o quê:
 * - admin_plataforma: todos os canteiristas.
 * - admin_associacao_geral: canteiristas das hortas da sua associação.
 * - admin_horta_geral: canteiristas da sua horta.
 * - canteirista: só consulta o próprio cadastro.
 * Cadastrar, editar, ativar e desativar é só para os cargos de administração.
 * Canteirista nunca é excluído: só inativado (as mensalidades em aberto são canceladas e os
 * canteiros dele ficam disponíveis). A horta vem da sessão de quem cadastra e os canteiros são
 * atribuídos só na edição do canteiro (AtribuicaoDeCanteiroService).
 */
class CanteiristaService
{
    private const CARGOS_ADMIN = ['admin_plataforma', 'admin_associacao_geral', 'admin_horta_geral'];

    protected CanteiristaRepository $CanteiristaRepository;
    protected CanteiroRepository $canteiroRepository;
    protected HortaService $HortaService;
    protected CargoRepository $cargoRepository;
    protected UsuarioService $usuarioService;
    protected HortaRepository $hortaRepository;
    protected CargoService $cargoService;
    protected AtribuicaoDeCanteiroService $atribuicao;
    protected MensalidadeDaAssociacaoRepository $mensalidadeRepository;

    public function __construct(CanteiristaRepository $CanteiristaRepository,
        CanteiroRepository $canteiroRepository,
        HortaService $HortaService,
        CargoRepository $cargoRepository,
        UsuarioService $usuarioService,
        HortaRepository $hortaRepository,
        CargoService $cargoService,
        AtribuicaoDeCanteiroService $atribuicao,
        MensalidadeDaAssociacaoRepository $mensalidadeRepository
    )
    {
        $this->atribuicao = $atribuicao;
        $this->mensalidadeRepository = $mensalidadeRepository;
        $this->hortaRepository = $hortaRepository;
        $this->cargoService = $cargoService;
        $this->CanteiristaRepository = $CanteiristaRepository;
        $this->canteiroRepository = $canteiroRepository;
        $this->HortaService = $HortaService;
        $this->cargoRepository = $cargoRepository;
        $this->usuarioService = $usuarioService;
    }

    public function findAllWhere(array $payloadUsuarioLogado)
    {
        $Canteiristas = $this->CanteiristaRepository->findAll();

        if ($this->getCargoSlug($payloadUsuarioLogado) === 'canteirista') {
            return $Canteiristas->filter(fn($c) => $c->usuario_uuid === $payloadUsuarioLogado['usuario_uuid'])->values();
        }

        $hortas = $this->hortasDoEscopo($payloadUsuarioLogado);
        if ($hortas === null) {
            return $Canteiristas;
        }
        return $Canteiristas->filter(fn($c) => in_array($c->horta_uuid, $hortas, true))->values();
    }

    public function findByUuid(string $uuid, array $payloadUsuarioLogado)
    {
        $Canteirista = $this->CanteiristaRepository->findByUuid($uuid);
        if (!$Canteirista) {
            return null;
        }

        if ($this->getCargoSlug($payloadUsuarioLogado) === 'canteirista') {
            if ($Canteirista->usuario_uuid !== $payloadUsuarioLogado['usuario_uuid']) {
                throw new AcessoNegadoException('Você só pode ver o seu próprio cadastro');
            }
            return $Canteirista;
        }

        $this->verificarHortaNoEscopo($Canteirista->horta_uuid, $payloadUsuarioLogado);
        return $Canteirista;
    }

    public function create(array $data, array $payloadUsuarioLogado): CanteiristaModel
    {
        return \Illuminate\Database\Capsule\Manager::connection()->transaction(
            fn() => $this->createWithUsuario($data, $payloadUsuarioLogado)
        );
    }

    private function createWithUsuario(array $data, array $payloadUsuarioLogado): CanteiristaModel
    {
        $this->verificarCargoAdmin($payloadUsuarioLogado);

        // Canteiros são atribuídos só na edição do canteiro
        unset($data['canteiros']);

        // A horta vem da sessão; só o admin da plataforma (sem horta na sessão) informa a horta
        if ($this->getCargoSlug($payloadUsuarioLogado) !== 'admin_plataforma' || empty($data['horta_uuid'])) {
            $data['horta_uuid'] = $payloadUsuarioLogado['horta_uuid'] ?? null;
        }

        if (empty($data['cpf'])) {
            throw new Exception("Cpf é obrigatório");
        }
        if (empty($data['nome_completo'])) {
            throw new Exception("Nome completo é obrigatório");
        }
        if (empty($data['telefone'])) {
            throw new Exception("Telefone é obrigatório");
        }
        if (empty($data['horta_uuid'])) {
            throw new Exception("Sua sessão não tem horta vinculada para cadastrar o canteirista");
        }

        $usuarioData = [
            'nome_completo' => $data['nome_completo'] ?? null,
            'cpf' => $data['cpf'] ?? null,
            'email' => $data['email'] ?? null,
            'senha' => $data['senha'] ?? null,
            'data_de_nascimento' => $data['data_de_nascimento'] ?? null,
            'apelido' => $data['apelido'] ?? null,
            'endereco_uuid' => $data['endereco_uuid'] ?? null,
        ];

        foreach (['cpf', 'nome_completo', 'email', 'senha', 'data_de_nascimento', 'apelido', 'endereco_uuid'] as $field) {
            unset($data[$field]);
        }

        $guarded = ['uuid','usuario_criador_uuid','data_de_criacao','data_de_ultima_alteracao', 'usuario_uuid'];
        foreach ($guarded as $g) unset($data[$g]);

        // Validações básicas
        $horta = $this->HortaService->findByUuid($data['horta_uuid'], $payloadUsuarioLogado);

        if (!$horta) {
            throw new Exception("Horta não encontrada");
        }
        $this->verificarHortaNoEscopo($horta->uuid, $payloadUsuarioLogado);

        // O usuário precisa saber a horta e a associação: elas vão no token e definem o que ele enxerga.
        $usuarioData['horta_uuid'] = $horta->uuid;
        $usuarioData['associacao_uuid'] = $horta->associacao_vinculada_uuid;

        // Validar dados do usuário
        if (empty($usuarioData['email'])) {
            throw new Exception("Email é obrigatório para criar o usuário");
        }
        if (empty($usuarioData['senha'])) {
            throw new Exception("Senha é obrigatória para criar o usuário");
        }
        if (empty($usuarioData['data_de_nascimento'])) {
            throw new Exception("Data de nascimento é obrigatória para criar o usuário");
        }
        if (empty($usuarioData['apelido'])) {
            throw new Exception("Apelido é obrigatório para criar o usuário");
        }

        $cargo = $this->cargoRepository->findAllWhere(['slug' => 'canteirista'])->first();
        if ($cargo) {
            $usuarioData['cargo_uuid'] = $cargo->uuid;
        }

        $usuario = $this->usuarioService->create($usuarioData, "NEW_ACCOUNT", $payloadUsuarioLogado);

        $data['uuid'] = Uuid::uuid1()->toString();
        $data['usuario_criador_uuid'] =  $payloadUsuarioLogado['usuario_uuid'];
        $data['usuario_alterador_uuid'] =  $payloadUsuarioLogado['usuario_uuid'];
        $data['usuario_uuid'] = $usuario->uuid;
        $data['ativo'] = 1;
        $data['excluido'] = 0;

        return $this->CanteiristaRepository->create($data);
    }

    public function update(string $uuid, array $data, array $payloadUsuarioLogado)
    {
        $this->verificarCargoAdmin($payloadUsuarioLogado);
        if (!$this->findByUuid($uuid, $payloadUsuarioLogado)) {
            return null;
        }
        // Horta e canteiros não mudam por aqui: a horta é a do cadastro e o canteiro é atribuído na edição dele.
        // Ativo/inativo tem regra própria (ativar/desativar).
        $ativo = array_key_exists('ativo', $data) ? filter_var($data['ativo'], FILTER_VALIDATE_BOOLEAN) : null;
        unset($data['canteiros'], $data['horta_uuid'], $data['ativo'], $data['excluido']);

        $usuarioData = [];
        foreach (['nome_completo', 'cpf', 'email', 'senha', 'data_de_nascimento', 'apelido', 'endereco_uuid'] as $field) {
            if (array_key_exists($field, $data)) {
                $usuarioData[$field] = $data[$field];
                unset($data[$field]);
            }
        }

        // Adiciona o UUID do usuário alterador
        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        // Remove campos que não devem ser atualizados
        unset($data['uuid']);
        unset($data['usuario_criador_uuid']);
        unset($data['usuario_uuid']);
        unset($data['data_de_criacao']);

        $Canteirista = $this->CanteiristaRepository->findByUuid($uuid);
        if (!$Canteirista) {
            return null;
        }

        if (!empty($usuarioData) && !empty($Canteirista->usuario_uuid)) {
            $this->usuarioService->update(
                $Canteirista->usuario_uuid,
                $usuarioData,
                $payloadUsuarioLogado['usuario_uuid'],
                $payloadUsuarioLogado
            );
        }

        $Canteirista = $this->CanteiristaRepository->update($uuid, $data);

        if ($Canteirista && $ativo !== null && $ativo !== (bool) $Canteirista->ativo) {
            $Canteirista = $ativo
                ? $this->ativar($uuid, $payloadUsuarioLogado)
                : $this->desativar($uuid, $payloadUsuarioLogado);
        }

        return $Canteirista;
    }

    // Canteirista não se exclui (tem histórico de mensalidades e canteiros): só se inativa
    public function delete(string $uuid, array $payloadUsuarioLogado)
    {
        throw new AcessoNegadoException('Canteirista não pode ser excluído. Inative o cadastro.');
    }

    /**
     * Ativa o acesso do canteirista (libera o login do usuário vinculado).
     *
     * @param string $uuid UUID do canteirista
     * @param array $payloadUsuarioLogado
     * @return CanteiristaModel|null
     */
    public function ativar(string $uuid, array $payloadUsuarioLogado): ?CanteiristaModel
    {
        return $this->setStatusAcesso(
            $uuid,
            'ativo',
            null,
            null,
            $payloadUsuarioLogado
        );
    }

    /**
     * Desativa o acesso do canteirista (bloqueia o login do usuário vinculado).
     *
     * @param string $uuid UUID do canteirista
     * @param array $payloadUsuarioLogado
     * @param string|null $motivo Motivo opcional do bloqueio
     * @return CanteiristaModel|null
     */
    public function desativar(string $uuid, array $payloadUsuarioLogado, ?string $motivo = null): ?CanteiristaModel
    {
        return DB::connection()->transaction(function () use ($uuid, $payloadUsuarioLogado, $motivo) {
            $canteirista = $this->setStatusAcesso($uuid, 'inativo', date('Y-m-d H:i:s'), $motivo, $payloadUsuarioLogado);
            if (!$canteirista) {
                return null;
            }

            // Inativo: mensalidades em aberto canceladas e canteiros liberados (ficam disponíveis)
            $this->mensalidadeRepository->cancelarEmAbertoDoUsuario($canteirista->usuario_uuid, $payloadUsuarioLogado['usuario_uuid']);
            $this->atribuicao->liberarCanteirosDoCanteirista($canteirista, $payloadUsuarioLogado['usuario_uuid']);

            return $this->CanteiristaRepository->findByUuid($uuid);
        });
    }

    private function setStatusAcesso(
        string $uuid,
        string $status,
        ?string $dataBloqueio,
        ?string $motivo,
        array $payloadUsuarioLogado
    ): ?CanteiristaModel {
        $this->verificarCargoAdmin($payloadUsuarioLogado);
        $canteirista = $this->findByUuid($uuid, $payloadUsuarioLogado);

        if (!$canteirista) {
            return null;
        }

        if (empty($canteirista->usuario_uuid)) {
            throw new Exception('Canteirista não possui usuário vinculado para alterar acesso');
        }

        $this->usuarioService->update(
            $canteirista->usuario_uuid,
            [
                'status_de_acesso' => $status,
                'data_bloqueio_acesso' => $dataBloqueio,
                'motivo_bloqueio_acesso' => $motivo,
            ],
            $payloadUsuarioLogado['usuario_uuid'],
            $payloadUsuarioLogado
        );

        $this->CanteiristaRepository->update($uuid, [
            'ativo' => $status === 'ativo' ? 1 : 0,
            'usuario_alterador_uuid' => $payloadUsuarioLogado['usuario_uuid'],
        ]);

        return $this->CanteiristaRepository->findByUuid($uuid);
    }

    /**
     * Lista canteiristas aplicando os filtros recebidos via query string.
     *
     * @param array $filtros
     * @param array $payloadUsuarioLogado
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function findByFilters(array $filtros, array $payloadUsuarioLogado)
    {
        $this->verificarCargoAdmin($payloadUsuarioLogado);

        // Restringe a busca às hortas do escopo de quem consulta.
        $hortas = $this->hortasDoEscopo($payloadUsuarioLogado);
        if ($hortas !== null) {
            $filtros['hortas_uuid'] = $hortas;
        }

        // Pesquisar por pedaços revelaria o CPF que a resposta mascara para este cargo
        if ($this->getCargoSlug($payloadUsuarioLogado) === 'admin_plataforma') {
            unset($filtros['cpf']);
        }

        return $this->CanteiristaRepository->findByFilters($filtros);
    }

    /**
     * Retorna estatísticas agregadas sobre os canteiristas.
     *
     * @param array $payloadUsuarioLogado
     * @param array $opcoes  meses (int) — janela para a série temporal mensal.
     * @return array
     */
    public function getEstatisticas(array $payloadUsuarioLogado, array $opcoes = []): array
    {
        $this->verificarCargoAdmin($payloadUsuarioLogado);

        $meses = isset($opcoes['meses']) ? (int) $opcoes['meses'] : 6;
        if ($meses < 1) {
            $meses = 6;
        }

        // Restringe as estatísticas às hortas do escopo (null = todas).
        $hortaUuid = $this->hortasDoEscopo($payloadUsuarioLogado);

        $total = $this->CanteiristaRepository->countTotal($hortaUuid);
        $comCanteiros = $this->CanteiristaRepository->countComCanteirosVinculados($hortaUuid);
        $semCanteiros = $total - $comCanteiros;
        $totalCanteirosVinculados = $this->CanteiristaRepository->countCanteirosVinculados($hortaUuid);

        $mediaCanteirosPorCanteirista = $total > 0
            ? round($totalCanteirosVinculados / $total, 2)
            : 0;

        return [
            'total' => $total,
            'com_canteiros_vinculados' => $comCanteiros,
            'sem_canteiros_vinculados' => $semCanteiros,
            'total_canteiros_vinculados' => $totalCanteirosVinculados,
            'media_canteiros_por_Canteirista' => $mediaCanteirosPorCanteirista,
            'por_horta' => $this->CanteiristaRepository->countPorHorta($hortaUuid),
            'por_mes' => $this->CanteiristaRepository->countPorMes($meses, $hortaUuid),
        ];
    }

    private function verificarCargoAdmin(array $payloadUsuarioLogado): void
    {
        if (!in_array($this->getCargoSlug($payloadUsuarioLogado), self::CARGOS_ADMIN, true)) {
            throw new AcessoNegadoException('Somente administradores podem gerenciar canteiristas');
        }
    }

    private function verificarHortaNoEscopo(?string $hortaUuid, array $payloadUsuarioLogado): void
    {
        $hortas = $this->hortasDoEscopo($payloadUsuarioLogado);
        if ($hortas !== null && !in_array($hortaUuid, $hortas, true)) {
            throw new AcessoNegadoException('Este canteirista não é da sua associação ou horta');
        }
    }

    // Hortas que o usuário enxerga: null para o admin da plataforma (todas).
    private function hortasDoEscopo(array $payloadUsuarioLogado): ?array
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);

        if ($cargo === 'admin_plataforma') {
            return null;
        }
        if ($cargo === 'admin_associacao_geral') {
            return $this->hortaRepository->findAllWhere([
                'associacao_vinculada_uuid' => $payloadUsuarioLogado['associacao_uuid'],
                'excluido' => 0,
            ])->pluck('uuid')->all();
        }
        return array_values(array_filter([$payloadUsuarioLogado['horta_uuid'] ?? null]));
    }

    private function getCargoSlug(array $payloadUsuarioLogado): string
    {
        return $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid'])->slug;
    }
}

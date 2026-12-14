<?php

namespace App\Services;

use App\Exceptions\AcessoNegadoException;
use App\Models\CanteiroModel;
use App\Repositories\CanteiroRepository;
use Respect\Validation\Validator as v;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Ramsey\Uuid\Uuid;

class CanteiroService
{
    protected CanteiroRepository $canteiroRepository;
    protected HortaService $hortaService;
    protected UsuarioService $usuarioService;
    protected CargoService $cargoService;
    protected AtribuicaoDeCanteiroService $atribuicao;

    public function __construct(
        CanteiroRepository $canteiroRepository,
        HortaService $hortaService,
        UsuarioService $usuarioService,
        CargoService $cargoService,
        AtribuicaoDeCanteiroService $atribuicao
    ) {
        $this->canteiroRepository = $canteiroRepository;
        $this->hortaService = $hortaService;
        $this->usuarioService = $usuarioService;
        $this->cargoService = $cargoService;
        $this->atribuicao = $atribuicao;
    }

    public function findAllWhere(array $payloadUsuarioLogado): Collection
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        switch ($cargo) {
            case 'admin_plataforma':
                return $this->canteiroRepository->findAllWhere(['excluido' => 0]);

            case 'admin_associacao_geral':
                $hortas = $this->hortaService->findAllWhere([], $payloadUsuarioLogado);
                $hortasUuids = $hortas->pluck('uuid')->toArray();

                return $this->canteiroRepository->findAllWhere(['excluido' => 0])
                    ->filter(fn($canteiro) => in_array($canteiro->horta_uuid, $hortasUuids))->values();

            case 'admin_horta_geral':
                return $this->canteiroRepository->findAllWhere([
                    'excluido' => 0,
                    'horta_uuid' => $payloadUsuarioLogado['horta_uuid']
                ]);

            case 'canteirista':
                return $this->queryCanteirosDoUsuario($payloadUsuarioLogado['usuario_uuid'])->with('horta')->get();

            default:
                throw new AcessoNegadoException('Permissão insuficiente para consultar canteiros');
        }
    }

    public function findByUuid(string $uuid, array $payloadUsuarioLogado): ?CanteiroModel
    {
        $canteiro = $this->canteiroRepository->findByUuid($uuid);
        if (!$canteiro || $canteiro->excluido) {
            throw new Exception('Canteiro não encontrado');
        }

        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        if ($cargo === 'canteirista') {
            $meu = $this->queryCanteirosDoUsuario($payloadUsuarioLogado['usuario_uuid'])->where('uuid', $uuid)->exists();
            if (!$meu) {
                throw new AcessoNegadoException('Você só pode ver os seus canteiros');
            }
            return $canteiro;
        }

        $this->assertCargoPodeAlterar($cargo);
        $this->assertPertencimento($cargo, $canteiro->horta, $payloadUsuarioLogado);
        return $canteiro;
    }

    public function create(array $data, array $payloadUsuarioLogado): CanteiroModel
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        $this->assertCargoPodeAlterar($cargo);

        $guarded = ['uuid','usuario_criador_uuid','data_de_criacao','data_de_ultima_alteracao','excluido'];
        foreach ($guarded as $g) unset($data[$g]);

        // Canteirista só é atribuído na edição do canteiro (AtribuicaoDeCanteiroService)
        unset($data['usuario_uuid'], $data['canteirista_uuid'], $data['data_ultima_colheita']);

        // A horta vem da sessão; só o admin da plataforma (sem horta na sessão) escolhe a horta
        if ($cargo !== 'admin_plataforma' || empty($data['horta_uuid'])) {
            $data['horta_uuid'] = $payloadUsuarioLogado['horta_uuid'] ?? null;
        }

        // Canteiro nasce livre: "Ocupado" só com canteirista atribuído
        if (($data['status'] ?? null) === AtribuicaoDeCanteiroService::STATUS_OCUPADO || empty($data['status'])) {
            $data['status'] = AtribuicaoDeCanteiroService::STATUS_DISPONIVEL;
        }

        // Mapear campo 'nome' para 'numero_identificador' se necessário
        if (isset($data['nome']) && !isset($data['numero_identificador'])) {
            $data['numero_identificador'] = $data['nome'];
            unset($data['nome']);
        }

        // Mapear campo 'area' para 'tamanho_m2' se necessário
        if (isset($data['area']) && !isset($data['tamanho_m2'])) {
            $data['tamanho_m2'] = $data['area'];
            unset($data['area']);
        }

        // Validação: Número identificador obrigatório
        if (empty($data['numero_identificador'])) {
            throw new Exception("Número identificador é obrigatório");
        }
        if (!is_string($data['numero_identificador']) || strlen(trim($data['numero_identificador'])) === 0) {
            throw new Exception("Número identificador deve ser uma string válida");
        }

        // Validação: Tamanho obrigatório e positivo
        if (empty($data['tamanho_m2'])) {
            throw new Exception("Tamanho em m² é obrigatório");
        }
        if (!is_numeric($data['tamanho_m2']) || $data['tamanho_m2'] <= 0) {
            throw new Exception("Tamanho deve ser um número positivo");
        }

        // Validação: Horta obrigatória
        if (empty($data['horta_uuid'])) {
            throw new Exception("Sua sessão não tem horta vinculada para cadastrar o canteiro");
        }
        if (!is_string($data['horta_uuid'])) {
            throw new Exception("UUID da horta deve ser uma string");
        }

        // Validação: Horta deve existir (usar repository para validação interna)
        $horta = $this->hortaService->findByUuidForValidation($data['horta_uuid']);
        if (!$horta || $horta->excluido) {
            throw new Exception("Horta não encontrada ou foi excluída");
        }
        $this->assertPertencimento($cargo, $horta, $payloadUsuarioLogado);

        $data['uuid'] = Uuid::uuid1()->toString();
        $data['usuario_criador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];
        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];
        $data['excluido'] = 0;

        $canteiro = $this->canteiroRepository->create($data);

        return $canteiro;
    }

    public function update(string $uuid, array $data, array $payloadUsuarioLogado): CanteiroModel
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        $this->assertCargoPodeAlterar($cargo);

        $canteiro = $this->canteiroRepository->findByUuid($uuid);
        if (!$canteiro || $canteiro->excluido) {
            throw new Exception('Canteiro não encontrado');
        }
        $this->assertPertencimento($cargo, $canteiro->horta, $payloadUsuarioLogado);

        // O canteiro não muda de horta (a horta vem da sessão de quem cadastrou)
        unset($data['horta_uuid'], $data['usuario_uuid'], $data['data_ultima_colheita'], $data['excluido'], $data['uuid']);

        // Atribuição de canteirista: só por aqui. Chave presente = o formulário decidiu o canteirista
        // (vazio libera o canteiro); data_inicio_canteirista = dia em que ele assumiu.
        $mudaCanteirista = array_key_exists('canteirista_uuid', $data);
        $canteiristaUuid = $data['canteirista_uuid'] ?? null;
        $dataInicio = $data['data_inicio_canteirista'] ?? null;
        unset($data['canteirista_uuid'], $data['data_inicio_canteirista']);

        // O status "Ocupado" é consequência de ter canteirista; o formulário só escolhe entre livre e em preparo
        $temCanteirista = $mudaCanteirista ? !empty($canteiristaUuid) : (bool) $this->atribuicao->vinculoAtual($canteiro->uuid);
        if ($temCanteirista) {
            unset($data['status']);
        } elseif (($data['status'] ?? null) === AtribuicaoDeCanteiroService::STATUS_OCUPADO) {
            $data['status'] = AtribuicaoDeCanteiroService::STATUS_DISPONIVEL;
        }

        // Mapear campo 'nome' para 'numero_identificador' se necessário
        if (isset($data['nome']) && !isset($data['numero_identificador'])) {
            $data['numero_identificador'] = $data['nome'];
            unset($data['nome']);
        }

        // Mapear campo 'area' para 'tamanho_m2' se necessário
        if (isset($data['area']) && !isset($data['tamanho_m2'])) {
            $data['tamanho_m2'] = $data['area'];
            unset($data['area']);
        }

        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return \Illuminate\Database\Capsule\Manager::connection()->transaction(function () use ($canteiro, $data, $mudaCanteirista, $canteiristaUuid, $dataInicio, $payloadUsuarioLogado) {
            $canteiro = $this->canteiroRepository->update($canteiro, $data);
            if ($mudaCanteirista) {
                $this->atribuicao->atribuir($canteiro, $canteiristaUuid ?: null, $dataInicio ?: null, $payloadUsuarioLogado['usuario_uuid']);
                $canteiro->refresh();
            }
            return $canteiro;
        });
    }

    public function delete(string $uuid, array $payloadUsuarioLogado): bool
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        $this->assertCargoPodeAlterar($cargo);

        $canteiro = $this->canteiroRepository->findByUuid($uuid);
        if (!$canteiro || $canteiro->excluido) {
            throw new Exception('Canteiro não encontrado');
        }
        $this->assertPertencimento($cargo, $canteiro->horta, $payloadUsuarioLogado);

        $vinculosAtivos = $canteiro->vinculos()->where('ativo', 1)->count();
        if ($vinculosAtivos > 0) {
            throw new Exception('Não é possível excluir o canteiro pois existem usuários vinculados ativamente a ele.');
        }

        $data = [
            'excluido' => 1,
            'usuario_alterador_uuid' => $payloadUsuarioLogado['usuario_uuid'],
        ];

        return $this->canteiroRepository->delete($canteiro, $data);
    }

    public function getSummaryMeusCanteiros($usuarioUuid)
    {
        $canteiros = $this->queryCanteirosDoUsuario($usuarioUuid)->get();

        $totalArea = $canteiros->sum('tamanho_m2');
        $totalCanteiros = $canteiros->count();
        $canteirosAtivos = $canteiros->filter(function ($c) {
            return in_array($c->status, ['Ocupado', 'Ativo']);
        })->count();

        return [
            'total_canteiros' => $totalCanteiros,
            'total_area_m2' => $totalArea,
            'canteiros_ativos' => $canteirosAtivos,
            'media_area_m2' => $totalCanteiros > 0 ? round($totalArea / $totalCanteiros, 2) : 0,
        ];
    }

    public function getSummaryAdmin($hortaUuid = null, array $payloadUsuarioLogado = [])
    {
        $query = CanteiroModel::where('excluido', 0);

        if (!empty($payloadUsuarioLogado)) {
            $cargo = $this->getCargoSlug($payloadUsuarioLogado);
            switch ($cargo) {
                case 'admin_plataforma':
                    break;

                case 'admin_associacao_geral':
                    $hortas = $this->hortaService->findAllWhere([], $payloadUsuarioLogado);
                    $hortasUuids = $hortas->pluck('uuid')->toArray();
                    $query->whereIn('horta_uuid', $hortasUuids);
                    break;

                case 'admin_horta_geral':
                    $query->where('horta_uuid', $payloadUsuarioLogado['horta_uuid']);
                    break;

                default:
                    throw new Exception("Acesso negado para este recurso");
            }
        }

        if ($hortaUuid) {
            $query->where('horta_uuid', $hortaUuid);
        }

        $total = $query->count();
        $ocupados = (clone $query)->where('status', 'Ocupado')->count();
        $disponiveis = (clone $query)->where('status', 'Disponível')->count();
        $emPreparo = (clone $query)->where('status', 'Em Preparo')->count();

        return [
            'total' => $total,
            'ocupados' => $ocupados,
            'disponiveis' => $disponiveis,
            'em_preparo' => $emPreparo,
            'percentual_ocupacao' => $total > 0 ? round(($ocupados / $total) * 100, 2) : 0,
        ];
    }

    public function findAllWhereEnhanced(array $params = [], array $payloadUsuarioLogado = []): Collection
    {
        $query = CanteiroModel::where('excluido', 0);

        if (!empty($payloadUsuarioLogado)) {
            $cargo = $this->getCargoSlug($payloadUsuarioLogado);
            switch ($cargo) {
                case 'admin_plataforma':
                    break;

                case 'admin_associacao_geral':
                    $hortas = $this->hortaService->findAllWhere([], $payloadUsuarioLogado);
                    $hortasUuids = $hortas->pluck('uuid')->toArray();
                    $query->whereIn('horta_uuid', $hortasUuids);
                    break;

                case 'admin_horta_geral':
                    $query->where('horta_uuid', $payloadUsuarioLogado['horta_uuid']);
                    break;

                case 'canteirista':
                    $query->whereIn('uuid', $this->queryCanteirosDoUsuario($payloadUsuarioLogado['usuario_uuid'])->select('uuid'));
                    break;

                default:
                    throw new AcessoNegadoException('Permissão insuficiente para consultar canteiros');
            }
        }

        // Search by number, horta name, canteirista name, CPF, localizacao
        if (!empty($params['search'])) {
            $search = '%' . trim($params['search']) . '%';
            // Pesquisar por pedaços revelaria o CPF para quem só o recebe mascarado
            $podeBuscarPorCpf = in_array($cargo ?? null, ['admin_associacao_geral', 'admin_horta_geral'], true);
            $query->where(function ($q) use ($search, $podeBuscarPorCpf) {
                $q->where('numero_identificador', 'like', $search)
                  ->orWhere('localizacao', 'like', $search)
                  ->orWhereHas('horta', function ($qh) use ($search) {
                      $qh->where('nome_da_horta', 'like', $search);
                  })
                  ->orWhereHas('usuarios', function ($qu) use ($search, $podeBuscarPorCpf) {
                      $qu->where('nome_completo', 'like', $search);
                      if ($podeBuscarPorCpf) {
                          $qu->orWhere('cpf', 'like', $search);
                      }
                  });
            });
        }

        // Filter by status
        if (!empty($params['status'])) {
            $query->where('status', $params['status']);
        }

        // Filter by horta
        if (!empty($params['horta_uuid'])) {
            $query->where('horta_uuid', $params['horta_uuid']);
        }

        return $query->with(['horta', 'usuarioCriador', 'usuarioAlterador', 'usuarios'])
                     ->get();
    }

    /** Helpers **/
    private function getCargoSlug(array $payloadUsuarioLogado): string
    {
        return $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid'])->slug;
    }

    private function assertCargoPodeAlterar(string $cargo): void
    {
        if (!in_array($cargo, ['admin_plataforma','admin_associacao_geral','admin_horta_geral'])) {
            throw new AcessoNegadoException("Você não tem permissão para criar/alterar/deletar canteiros");
        }
    }

    private function assertPertencimento(string $cargo, $horta, array $payloadUsuarioLogado): void
    {
        switch ($cargo) {
            case 'admin_associacao_geral':
                if (!$horta || $horta->associacao_vinculada_uuid !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new AcessoNegadoException("Este canteiro não é de uma horta da sua associação");
                }
                break;

            case 'admin_horta_geral':
                if (!$horta || $horta->uuid !== $payloadUsuarioLogado['horta_uuid']) {
                    throw new AcessoNegadoException("Este canteiro não é da sua horta");
                }
                break;
        }
    }

    // Canteiros do usuário: vínculo vigente em canteiros_e_usuarios
    private function queryCanteirosDoUsuario(string $usuarioUuid)
    {
        return CanteiroModel::where('excluido', 0)
            ->whereHas('usuarios', function ($qu) use ($usuarioUuid) {
                $qu->where('usuario_uuid', $usuarioUuid);
            });
    }
}

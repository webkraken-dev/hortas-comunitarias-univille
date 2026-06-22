<?php

namespace App\Services;

use App\Models\HortaModel;
use App\Repositories\HortaRepository;
use App\Repositories\UsuarioRepository;
use Respect\Validation\Validator as v;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Ramsey\Uuid\Uuid;

class HortaService
{
    protected HortaRepository $hortaRepository;
    protected AssociacaoService $associacaoService;
    protected EnderecoService $enderecoService;
    protected CargoService $cargoService;
    protected UsuarioRepository $usuarioRepository;

    public function __construct(
        HortaRepository $hortaRepository,
        AssociacaoService $associacaoService,
        EnderecoService $enderecoService,
        CargoService $cargoService,
        UsuarioRepository $usuarioRepository
    ) {
        $this->hortaRepository = $hortaRepository;
        $this->associacaoService = $associacaoService;
        $this->cargoService = $cargoService;
        $this->enderecoService = $enderecoService;
        $this->usuarioRepository = $usuarioRepository;
    }

    public function findAllWhere(array $condition = [], array $payloadUsuarioLogado = []): Collection
    {
        return $this->hortaRepository->findAllWhere(array_merge(['excluido' => 0], $condition));
        
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        
        switch ($cargo) {
            case 'admin_plataforma':
                return $this->hortaRepository->findAllWhere(array_merge(['excluido' => 0], $condition));
                
            case 'admin_associacao_geral':
                return $this->hortaRepository->findAllWhere(array_merge([
                    'excluido' => 0,
                    'associacao_vinculada_uuid' => $payloadUsuarioLogado['associacao_uuid']
                ], $condition));
                
            case 'admin_horta_geral':
            case 'canteirista':
            case 'dependente':
                return $this->hortaRepository->findAllWhere(array_merge([
                    'excluido' => 0,
                    'uuid' => $payloadUsuarioLogado['horta_uuid']
                ], $condition));
                
            default:
                throw new Exception("Permissão insuficiente | findAllWhere");
        }
    }

    public function findAllForListing(array $condition = [], array $payloadUsuarioLogado = []): Collection
    {
        return $this->hortaRepository->findAllForListing(
            array_merge(['excluido' => 0], $condition)
        );
    }

    private function getHortaUuidsAtivas(Collection $hortas): array
    {
        return $hortas
            ->filter(fn($horta) => (int) $horta->excluido === 0)
            ->pluck('uuid')
            ->toArray();
    }

    public function countTotalCanteiros(array $payloadUsuarioLogado): int
    {
        $hortas = $this->findAllForListing([], $payloadUsuarioLogado);

        return $this->hortaRepository->countCanteirosTotal($this->getHortaUuidsAtivas($hortas));
    }

    public function countCanteirosPorHorta(string $hortaUuid, array $payloadUsuarioLogado): int
    {
        $this->findByUuid($hortaUuid, $payloadUsuarioLogado);

        return $this->hortaRepository->countCanteirosPorHorta($hortaUuid);
    }

    public function getEstatisticas(array $payloadUsuarioLogado): array
    {
        $hortas = $this->findAllForListing([], $payloadUsuarioLogado);

        $hortasAtivas = $hortas->filter(function ($horta) {
            return ($horta->status_da_horta ?? 'ativo') === 'ativo';
        })->count();

        return [
            'total_hortas' => $hortas->count(),
            'hortas_ativas' => $hortasAtivas,
            'total_canteiros' => $this->hortaRepository->countCanteirosTotal(
                $this->getHortaUuidsAtivas($hortas)
            ),
        ];
    }
    
    public function findByUuid(string $uuid, array $payloadUsuarioLogado): ?HortaModel
    {
        $horta = $this->hortaRepository->findByUuid($uuid);
        if (!$horta) {
            throw new Exception('Horta não encontrada');
        }
        
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        
        switch ($cargo) {
            case 'admin_plataforma':
                return $horta;
                
            case 'admin_associacao_geral':
                if ($horta->associacao_vinculada_uuid !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new Exception("Você não tem permissão para acessar esta horta");
                }
                return $horta;
                
            case 'admin_horta_geral':
            case 'canteirista':
            case 'dependente':
                if ($horta->uuid !== $payloadUsuarioLogado['horta_uuid']) {
                    throw new Exception("Você não tem permissão para acessar esta horta");
                }
                return $horta;
                
            default:
                throw new Exception("Permissão insuficiente | findByUuid");
        }
    }

    public function findResponsaveisDisponiveis(array $payloadUsuarioLogado): array
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);

        if (!in_array($cargo, ['admin_plataforma', 'admin_associacao_geral'], true)) {
            throw new Exception('Permissão insuficiente | findResponsaveisDisponiveis');
        }

        $mapUsuario = function ($usuario) {
            return [
                'uuid' => $usuario->uuid,
                'nome' => $usuario->nome_completo,
                'email' => $usuario->email,
            ];
        };

        return [
            'administradores' => $this->usuarioRepository
                ->findByCargoSlugs(['admin_horta_geral'])
                ->map($mapUsuario)
                ->values()
                ->all(),
            'tesoureiros' => $this->usuarioRepository
                ->findByCargoSlugs(['tesoureiro_horta'])
                ->map($mapUsuario)
                ->values()
                ->all(),
        ];
    }

    public function create(array $data, array $payloadUsuarioLogado): HortaModel
    {
        
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);

        switch ($cargo) { 
            case 'admin_plataforma':
                break;
                
            case 'admin_associacao_geral':
                if (!empty($data['associacao_vinculada_uuid']) && $data['associacao_vinculada_uuid'] !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new Exception("Você só pode criar hortas para sua própria associação");
                }
                break;
                
            default:
                throw new Exception("Permissão insuficiente 0,1 | create");
        }

        $localizacao = trim($data['localizacao'] ?? '');
        $this->mapFrontendFields($data);

        if (empty($data['nome_da_horta'])) {
            throw new Exception("Nome da horta é obrigatório");
        }

        if (!isset($data['percentual_taxa_associado'])) {
            $data['percentual_taxa_associado'] = 0.0;
        }
        if (!isset($data['tipo_de_liberacao'])) {
            $data['tipo_de_liberacao'] = 1;
        }

        $this->applyStatus($data, defaultActive: true);

        if ($localizacao !== '') {
            $data['endereco_uuid'] = $this->createEnderecoFromLocalizacao($localizacao, $payloadUsuarioLogado);
        } elseif (empty($data['endereco_uuid'])) {
            throw new Exception('Localização é obrigatória');
        }

        if (empty($data['associacao_vinculada_uuid'])) {
            if (!empty($payloadUsuarioLogado['associacao_uuid'])) {
                $data['associacao_vinculada_uuid'] = $payloadUsuarioLogado['associacao_uuid'];
            } else {
                throw new Exception('Associação vinculada é obrigatória');
            }
        }

        $this->associacaoService->findByUuid($data['associacao_vinculada_uuid'], $payloadUsuarioLogado);
        $this->enderecoService->findByUuid($data['endereco_uuid'], $payloadUsuarioLogado);
        $this->validateResponsavelUuid($data['administrador_uuid'] ?? null, 'admin_horta_geral');
        $this->validateResponsavelUuid($data['tesoureiro_uuid'] ?? null, 'tesoureiro_horta');

        $guarded = ['uuid', 'usuario_criador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao'];
        foreach ($guarded as $g) {
            unset($data[$g]);
        }

        $data['uuid'] = Uuid::uuid1()->toString();
        $data['usuario_criador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];
        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return $this->hortaRepository->create($data);
    }

    public function update(string $uuid, array $data, array $payloadUsuarioLogado): HortaModel
    {
        $horta = $this->hortaRepository->findByUuid($uuid);
        if (!$horta) {
            throw new Exception('Horta não encontrada');
        }
        
        
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        
        switch ($cargo) { 
            case 'admin_plataforma':
                break;
                
            case 'admin_associacao_geral':
                if ($horta->associacao_vinculada_uuid !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new Exception("Você não tem permissão para editar esta horta");
                }
                break;
                
            case 'admin_horta_geral':
                if ($horta->uuid !== $payloadUsuarioLogado['horta_uuid']) {
                    throw new Exception("Você não tem permissão para editar esta horta");
                }
                break;
                
            default:
                throw new Exception("Permissão insuficiente 0,1,2 | update");
        }

        $localizacao = array_key_exists('localizacao', $data) ? trim((string) $data['localizacao']) : null;
        $this->mapFrontendFields($data);

        if ($localizacao !== null && $localizacao !== '') {
            if ($horta->endereco_uuid) {
                $this->enderecoService->update(
                    $horta->endereco_uuid,
                    ['logradouro' => $localizacao],
                    $payloadUsuarioLogado
                );
            } else {
                $data['endereco_uuid'] = $this->createEnderecoFromLocalizacao($localizacao, $payloadUsuarioLogado);
            }
        }

        if (!empty($data['associacao_vinculada_uuid'])) {
            $this->associacaoService->findByUuid($data['associacao_vinculada_uuid'], $payloadUsuarioLogado);
        }

        if (array_key_exists('administrador_uuid', $data)) {
            $this->validateResponsavelUuid($data['administrador_uuid'], 'admin_horta_geral');
        }

        if (array_key_exists('tesoureiro_uuid', $data)) {
            $this->validateResponsavelUuid($data['tesoureiro_uuid'], 'tesoureiro_horta');
        }

        $this->applyStatus($data);

        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return $this->hortaRepository->update($horta, $data);
    }

    public function delete(string $uuid, array $payloadUsuarioLogado): bool {
        $horta = $this->hortaRepository->findByUuid($uuid);
        if (!$horta || $horta->excluido) {
            throw new Exception('Horta não encontrada');
        }
        
        
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        
        switch ($cargo) { 
            case 'admin_plataforma':
                // Pode deletar qualquer horta
                break;
                
            case 'admin_associacao_geral':
                // Só pode deletar hortas da sua associação
                if ($horta->associacao_vinculada_uuid !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new Exception("Você não tem permissão para deletar esta horta");
                }
                break;
                
            case 'admin_horta_geral':
                // Só pode deletar sua própria horta
                if ($horta->uuid !== $payloadUsuarioLogado['horta_uuid']) {
                    throw new Exception("Você não tem permissão para deletar esta horta");
                }
                break;
                
            default:
                throw new Exception("Permissão insuficiente 0,1,2 | delete");
        }
        

        $data = [
            'excluido' => 1,
            'usuario_alterador_uuid' => $payloadUsuarioLogado['usuario_uuid'],
        ];

        if (!$this->hortaRepository->update($horta, $data)) {
            throw new Exception('Erro ao excluir horta');
        }

        return true;
    }

    public function resolveStatus(HortaModel $horta): string
    {
        if ((int) $horta->excluido === 1) {
            return 'excluido';
        }

        $status = $horta->status_da_horta ?? 'ativo';

        if (!in_array($status, ['ativo', 'inativo', 'manutencao'], true)) {
            return 'ativo';
        }

        return $status;
    }

    private function getCargoSlug(array $payloadUsuarioLogado): string
    {
        return $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid'])->slug;
    }

    private function mapFrontendFields(array &$data): void
    {
        if (isset($data['nome']) && !isset($data['nome_da_horta'])) {
            $data['nome_da_horta'] = $data['nome'];
            unset($data['nome']);
        }

        if (isset($data['telefone'])) {
            $data['telefone_de_contato'] = $data['telefone'];
            unset($data['telefone']);
        }

        if (isset($data['administrador']) && !isset($data['administrador_uuid'])) {
            $data['administrador_uuid'] = $data['administrador'] ?: null;
            unset($data['administrador']);
        }

        if (isset($data['tesoureiro']) && !isset($data['tesoureiro_uuid'])) {
            $data['tesoureiro_uuid'] = $data['tesoureiro'] ?: null;
            unset($data['tesoureiro']);
        }

        unset($data['localizacao'], $data['responsavel'], $data['nome_do_responsavel'], $data['id']);
    }

    private function applyStatus(array &$data, bool $defaultActive = false): void
    {
        if (!isset($data['status'])) {
            if ($defaultActive) {
                $data['excluido'] = 0;
                $data['status_da_horta'] = 'ativo';
            }
            return;
        }

        switch ($data['status']) {
            case 'ativo':
                $data['excluido'] = 0;
                $data['status_da_horta'] = 'ativo';
                break;
            case 'manutencao':
                $data['excluido'] = 0;
                $data['status_da_horta'] = 'manutencao';
                break;
            case 'inativo':
                $data['excluido'] = 0;
                $data['status_da_horta'] = 'inativo';
                break;
            default:
                throw new Exception('Status inválido');
        }

        unset($data['status']);
    }

    private function createEnderecoFromLocalizacao(string $localizacao, array $payloadUsuarioLogado): string
    {
        $endereco = $this->enderecoService->create([
            'tipo_logradouro' => 'Local',
            'logradouro' => $localizacao,
            'numero' => 'S/N',
            'complemento' => '',
            'bairro' => '',
            'cidade' => 'Não informado',
            'estado' => 'SC',
            'cep' => '00000-000',
            'latitude' => null,
            'longitude' => null,
        ], $payloadUsuarioLogado);

        return $endereco->uuid;
    }

    private function validateResponsavelUuid(?string $uuid, string $cargoSlug): void
    {
        if (empty($uuid)) {
            return;
        }

        $usuario = $this->usuarioRepository->findByUuid($uuid);
        if (!$usuario || $usuario->excluido) {
            throw new Exception('Usuário responsável não encontrado');
        }

        $usuario->load('cargo');
        if (!$usuario->cargo || $usuario->cargo->slug !== $cargoSlug) {
            throw new Exception('Usuário selecionado não possui o cargo adequado');
        }
    }
}

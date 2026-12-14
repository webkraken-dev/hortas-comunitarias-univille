<?php

namespace App\Services;

use App\Exceptions\AcessoNegadoException;
use App\Repositories\CanteiristaRepository;
use App\Repositories\UsuarioRepository;
use Respect\Validation\Validator as v;
use Ramsey\Uuid\Uuid;
use App\Models\UsuarioModel;
use App\Services\AssociacaoService;
use App\Services\CargoService;
use App\Services\ChaveService;
use App\Services\EnderecoService;
use App\Services\HortaService;
use App\Exceptions\ConflitoException;
use App\Exceptions\RecursoNaoEncontradoException;
use Illuminate\Database\Eloquent\Collection;

class UsuarioService
{
    // Cargos que cada admin pode atribuir a outros usuários (ninguém sobe acima do próprio cargo)
    private const CARGOS_ATRIBUIVEIS = [
        'admin_associacao_geral' => ['admin_associacao_geral', 'admin_horta_geral', 'canteirista'],
        'admin_horta_geral' => ['canteirista'],
    ];

    // O canteirista só altera estes campos do próprio perfil
    private const CAMPOS_PERFIL_CANTEIRISTA = ['email', 'telefone'];

    protected $usuarioRepository;
    protected $canteiristaRepository;
    protected $cargoService;
    protected $associacaoService;
    protected $hortaService;
    protected $enderecoService;
    protected $chaveService;

    public function __construct(
        UsuarioRepository $usuarioRepository,
        CargoService $cargoService,
        AssociacaoService $associacaoService,
        HortaService $hortaService,
        EnderecoService $enderecoService,
        ChaveService $chaveService,
        CanteiristaRepository $canteiristaRepository
    ) {
        $this->usuarioRepository = $usuarioRepository;
        $this->canteiristaRepository = $canteiristaRepository;
        $this->cargoService = $cargoService;
        $this->associacaoService = $associacaoService;
        $this->hortaService = $hortaService;
        $this->enderecoService = $enderecoService;
        $this->chaveService = $chaveService;
    }

    public function findAllWhere(array $payloadUsuarioLogado): Collection
    {
        $cargo = $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid']);

        switch ($cargo->slug) {
            case "admin_plataforma":
                return $this->usuarioRepository->findAllWhere(['excluido' => 0]);
            case 'admin_associacao_geral':
                return $this->usuarioRepository->findAllWhere(['excluido' => 0, 'associacao_uuid' => $payloadUsuarioLogado['associacao_uuid']]);
            case 'admin_horta_geral':
                return $this->usuarioRepository->findAllWhere(['excluido' => 0, 'horta_uuid' => $payloadUsuarioLogado['horta_uuid']]);
            case 'canteirista':
                return $this->usuarioRepository->findAllWhere(['excluido' => 0, 'uuid' => $payloadUsuarioLogado['usuario_uuid']]);
            default:
                throw new AcessoNegadoException('Permissão insuficiente para listar usuários');
        }
    }

    public function findByUuid(string $uuid, array $payloadUsuarioLogado): ?UsuarioModel
    {

        $usuario = $this->usuarioRepository->findByUuid($uuid);
        if (!$usuario || $usuario->excluido) {
            throw new RecursoNaoEncontradoException('Usuário não encontrado');
        }

        // Qualquer pessoa logada vê o próprio perfil
        if ($usuario->uuid === $payloadUsuarioLogado['usuario_uuid']) {
            return $usuario;
        }

        $cargo = $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid']);

        switch ($cargo->slug) {
            case "admin_plataforma":
                return $usuario;
            case 'admin_associacao_geral':
                if ($usuario->associacao_uuid != $payloadUsuarioLogado['associacao_uuid']) {
                    throw new AcessoNegadoException('Usuário não pertence à sua associação');
                }
                return $usuario;
            case 'admin_horta_geral':
                if ($usuario->horta_uuid != $payloadUsuarioLogado['horta_uuid']) {
                    throw new AcessoNegadoException('Usuário não pertence à sua horta');
                }
                return $usuario;
            default:
                throw new AcessoNegadoException('Você só pode ver o seu próprio perfil');
        }
    }
    public function findByEmail(string $email): ?UsuarioModel
    {
        $usuario = $this->usuarioRepository->findByEmail($email);
        if (!$usuario || $usuario->excluido) {
            throw new RecursoNaoEncontradoException('Usuário não encontrado');
        }
        return $usuario;
    }

    public function create(array $data, string $uuidUsuarioLogado, array $payloadUsuarioLogado): UsuarioModel
    {
        if ($uuidUsuarioLogado == "NEW_ACCOUNT") {
            v::key('nome_completo', v::stringType()->notEmpty())
                ->key('cpf', v::cpf())
                ->key('email', v::email())
                ->key('senha', v::stringType()->length(6, null))
                ->key('data_de_nascimento', v::date())
                ->key('apelido', v::stringType()->notEmpty())
                ->assert($data);

            $email = $data['email'];
            $usuarioComEsseEmail = $this->usuarioRepository->findByEmail($email);
            if ($usuarioComEsseEmail) {
                throw new ConflitoException('Já existe um usuário com este e-mail');
            }

            $cpf = $data['cpf'];
            $usuarioComEsseCPF = $this->usuarioRepository->findByCpf($cpf);
            if ($usuarioComEsseCPF) {
                throw new ConflitoException('Já existe um usuário com este CPF');
            }

            $guarded = ['uuid', 'usuario_criador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao'];
            foreach ($guarded as $g)
                unset($data[$g]);

            $data['uuid'] = Uuid::uuid1()->toString();
            $data['senha'] = password_hash($data['senha'], PASSWORD_DEFAULT);
            $data['status_de_acesso'] = 1;
            $data['responsavel_da_conta'] = 0;
            $data['data_bloqueio_acesso'] = null;
            $data['usuario_associado_uuid'] = null;
            $data['motivo_bloqueio_acesso'] = null;
            $data['usuario_criador_uuid'] = $uuidUsuarioLogado;
            $data['usuario_alterador_uuid'] = $uuidUsuarioLogado;

            if (!empty($data['cargo_uuid'])) {
                $this->cargoService->findByUuidInternal($data['cargo_uuid']);
            }

            if (!empty($data['associacao_uuid'])) {
                $this->associacaoService->findByUuid($data['associacao_uuid'], $payloadUsuarioLogado);
            }

            if (!empty($data['horta_uuid'])) {
                $this->hortaService->findByUuid($data['horta_uuid'], $payloadUsuarioLogado);
            }

            if (!empty($data['endereco_uuid'])) {
                $this->enderecoService->findByUuid($data['endereco_uuid'], $payloadUsuarioLogado);
            }

            if (!empty($data['chave_uuid'])) {
                $this->chaveService->findByUuid($data['chave_uuid'], $payloadUsuarioLogado);
            }

            return $this->usuarioRepository->create($data);
        } else {
            $cargo = $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid']);
            $this->verificarCargoAtribuivel($cargo->slug, $data['cargo_uuid'] ?? null);

            // Canteirista sempre pertence a uma horta: sem horta informada, usa a da sessão
            if ($this->ehCargoCanteirista($data['cargo_uuid'] ?? null) && empty($data['horta_uuid'])) {
                $data['horta_uuid'] = $payloadUsuarioLogado['horta_uuid'] ?? null;
                if (empty($data['horta_uuid'])) {
                    throw new \InvalidArgumentException('Informe a horta do canteirista');
                }
            }

            switch ($cargo->slug) {
                case "admin_plataforma":
                    v::key('nome_completo', v::stringType()->notEmpty())
                    ->key('cpf', v::cpf())
                    ->key('email', v::email())
                    ->key('senha', v::stringType()->length(6, null))
                    ->key('dias_ausente', v::intVal()->positive())
                    ->key('data_de_nascimento', v::date())
                    ->key('apelido', v::stringType()->notEmpty())
                    ->key('taxa_associado_em_centavos', v::intVal()->positive(), false)
                    ->key('associacao_uuid', v::uuid(), false)
                    ->key('horta_uuid', v::uuid(), false)
                    ->key('cargo_uuid', v::uuid(), false)
                    ->key('chave_uuid', v::uuid(), false)
                    ->key('endereco_uuid', v::uuid(), false)
                    ->assert($data);

                    $email = $data['email'];
                    $usuarioComEsseEmail = $this->usuarioRepository->findByEmail($email);
                    if ($usuarioComEsseEmail) {
                        throw new ConflitoException('Já existe um usuário com este e-mail');
                    }

                    $cpf = $data['cpf'];
                    $usuarioComEsseCPF = $this->usuarioRepository->findByCpf($cpf);
                    if ($usuarioComEsseCPF) {
                        throw new ConflitoException('Já existe um usuário com este CPF');
                    }

                    $guarded = ['uuid', 'usuario_criador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao'];
                    foreach ($guarded as $g)
                        unset($data[$g]);

                    $data['uuid'] = Uuid::uuid1()->toString();
                    $data['senha'] = password_hash($data['senha'], PASSWORD_DEFAULT);
                    $data['status_de_acesso'] = 1;
                    $data['responsavel_da_conta'] = 0;
                    $data['data_bloqueio_acesso'] = null;
                    $data['usuario_associado_uuid'] = null;
                    $data['motivo_bloqueio_acesso'] = null;
                    $data['usuario_criador_uuid'] = $uuidUsuarioLogado;
                    $data['usuario_alterador_uuid'] = $uuidUsuarioLogado;

                    if (!empty($data['cargo_uuid'])) {
                        $this->cargoService->findByUuidInternal($data['cargo_uuid']);
                    }

                    if (!empty($data['associacao_uuid'])) {
                        $this->associacaoService->findByUuid($data['associacao_uuid'], $payloadUsuarioLogado);
                    }

                    if (!empty($data['horta_uuid'])) {
                        $this->hortaService->findByUuid($data['horta_uuid'], $payloadUsuarioLogado);
                    }

                    if (!empty($data['endereco_uuid'])) {
                        $this->enderecoService->findByUuid($data['endereco_uuid'], $payloadUsuarioLogado);
                    }

                    if (!empty($data['chave_uuid'])) {
                        $this->chaveService->findByUuid($data['chave_uuid'], $payloadUsuarioLogado);
                    }

                    return $this->garantirCadastroDeCanteirista($this->usuarioRepository->create($data), $uuidUsuarioLogado);
                    break;
                case 'admin_associacao_geral':
                    v::key('nome_completo', v::stringType()->notEmpty())
                        ->key('cpf', v::cpf())
                        ->key('email', v::email())
                        ->key('senha', v::stringType()->length(6, null))
                        ->key('dias_ausente', v::intVal()->positive())
                        ->key('data_de_nascimento', v::date())
                        ->key('apelido', v::stringType()->notEmpty())
                        ->key('taxa_associado_em_centavos', v::intVal()->positive(), false)
                        ->key('associacao_uuid', v::uuid(), false)
                        ->key('horta_uuid', v::uuid(), false)
                        ->key('cargo_uuid', v::uuid(), false)
                        ->key('chave_uuid', v::uuid(), false)
                        ->key('endereco_uuid', v::uuid(), false)
                        ->assert($data);

                    $email = $data['email'];
                    $usuarioComEsseEmail = $this->usuarioRepository->findByEmail($email);
                    if ($usuarioComEsseEmail) {
                        throw new ConflitoException('Já existe um usuário com este e-mail');
                    }

                    $cpf = $data['cpf'];
                    $usuarioComEsseCPF = $this->usuarioRepository->findByCpf($cpf);
                    if ($usuarioComEsseCPF) {
                        throw new ConflitoException('Já existe um usuário com este CPF');
                    }

                    $guarded = ['uuid', 'usuario_criador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao'];
                    foreach ($guarded as $g)
                        unset($data[$g]);

                    $data['uuid'] = Uuid::uuid1()->toString();
                    $data['senha'] = password_hash($data['senha'], PASSWORD_DEFAULT);
                    $data['status_de_acesso'] = 1;
                    $data['responsavel_da_conta'] = 0;
                    $data['data_bloqueio_acesso'] = null;
                    $data['usuario_associado_uuid'] = null;
                    $data['motivo_bloqueio_acesso'] = null;
                    $data['usuario_criador_uuid'] = $uuidUsuarioLogado;
                    $data['usuario_alterador_uuid'] = $uuidUsuarioLogado;

                    if (!empty($data['cargo_uuid'])) {
                        $this->cargoService->findByUuidInternal($data['cargo_uuid']);
                    }

                    $data['associacao_uuid'] = $payloadUsuarioLogado['associacao_uuid'];

                    // Horta deve pertencer a associacao_uuid de quem está tentando atribuir
                    if (!empty($data['horta_uuid'])) {
                        $horta = $this->hortaService->findByUuid($data['horta_uuid'], $payloadUsuarioLogado);
                        if ($horta->associacao_vinculada_uuid != $payloadUsuarioLogado['associacao_uuid']) {
                            throw new AcessoNegadoException('Horta inválida para sua associação UUID');
                        }
                    }

                    if (!empty($data['endereco_uuid'])) {
                        $this->enderecoService->findByUuid($data['endereco_uuid'], $payloadUsuarioLogado);
                    }
                    // Chave deve pertencer a um horta_uuid cuja horta tem o mesmo associacao_uuid de quem está tentando atribuir
                    if (!empty($data['chave_uuid'])) {
                        $chave = $this->chaveService->findByUuid($data['chave_uuid'], $payloadUsuarioLogado);
                        $horta = $this->hortaService->findByUuid($chave->horta_uuid, $payloadUsuarioLogado);
                        if ($horta->associacao_vinculada_uuid != $payloadUsuarioLogado['associacao_uuid']) {
                            throw new AcessoNegadoException('Chave inválida para horta que não é de sua associação UUID');
                        }
                    }
                    return $this->garantirCadastroDeCanteirista($this->usuarioRepository->create($data), $uuidUsuarioLogado);
                    break;
                case 'admin_horta_geral':
                    v::key('nome_completo', v::stringType()->notEmpty())
                        ->key('cpf', v::cpf())
                        ->key('email', v::email())
                        ->key('senha', v::stringType()->length(6, null))
                        ->key('dias_ausente', v::intVal()->positive())
                        ->key('data_de_nascimento', v::date())
                        ->key('apelido', v::stringType()->notEmpty())
                        ->key('taxa_associado_em_centavos', v::intVal()->positive(), false)
                        ->key('associacao_uuid', v::uuid(), false)
                        ->key('horta_uuid', v::uuid(), false)
                        ->key('cargo_uuid', v::uuid(), false)
                        ->key('chave_uuid', v::uuid(), false)
                        ->key('endereco_uuid', v::uuid(), false)
                        ->assert($data);

                    $email = $data['email'];
                    $usuarioComEsseEmail = $this->usuarioRepository->findByEmail($email);
                    if ($usuarioComEsseEmail) {
                        throw new ConflitoException('Já existe um usuário com este e-mail');
                    }

                    $cpf = $data['cpf'];
                    $usuarioComEsseCPF = $this->usuarioRepository->findByCpf($cpf);
                    if ($usuarioComEsseCPF) {
                        throw new ConflitoException('Já existe um usuário com este CPF');
                    }

                    $guarded = ['uuid', 'usuario_criador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao'];
                    foreach ($guarded as $g)
                        unset($data[$g]);

                    $data['uuid'] = Uuid::uuid1()->toString();
                    $data['senha'] = password_hash($data['senha'], PASSWORD_DEFAULT);
                    $data['status_de_acesso'] = 1;
                    $data['responsavel_da_conta'] = 0;
                    $data['data_bloqueio_acesso'] = null;
                    $data['usuario_associado_uuid'] = null;
                    $data['motivo_bloqueio_acesso'] = null;
                    $data['usuario_criador_uuid'] = $uuidUsuarioLogado;
                    $data['usuario_alterador_uuid'] = $uuidUsuarioLogado;

                    if (!empty($data['cargo_uuid'])) {
                        $this->cargoService->findByUuidInternal($data['cargo_uuid']);
                    }

                    $data['associacao_uuid'] = $payloadUsuarioLogado['associacao_uuid'];

                    // Horta deve pertencer a associacao_uuid de quem está tentando atribuir
                    if (!empty($data['horta_uuid'])) {
                        if ($data['horta_uuid'] != $payloadUsuarioLogado['horta_uuid']) {
                            throw new AcessoNegadoException('Horta inválida para sua horta UUID');
                        }
                    }

                    if (!empty($data['endereco_uuid'])) {
                        $this->enderecoService->findByUuid($data['endereco_uuid'], $payloadUsuarioLogado);
                    }
                    // Chave deve pertencer a um horta_uuid cuja horta tem o mesmo associacao_uuid de quem está tentando atribuir
                    if (!empty($data['chave_uuid'])) {
                        $chave = $this->chaveService->findByUuid($data['chave_uuid'], $payloadUsuarioLogado);
                        if ($chave->horta_uuid != $payloadUsuarioLogado['horta_uuid']) {
                            throw new AcessoNegadoException('Chave inválida para sua horta UUID');
                        }
                    }
                    return $this->garantirCadastroDeCanteirista($this->usuarioRepository->create($data), $uuidUsuarioLogado);
                    break;
                default:
                    throw new AcessoNegadoException('Você não tem permissão para criar usuários');
            }
        }
    }


    public function update(string $uuid, array $data, string $uuidUsuarioLogado, array $payloadUsuarioLogado): UsuarioModel
    {
        $usuario = $this->usuarioRepository->findByUuid($uuid);
        if (!$usuario || $usuario->excluido) {
            throw new RecursoNaoEncontradoException('Usuário não encontrado');
        }

        $cargo = $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid']);

        if ($cargo->slug === 'canteirista') {
            return $this->updatePerfilCanteirista($usuario, $data, $payloadUsuarioLogado);
        }

        $this->verificarCargoAtribuivel($cargo->slug, $data['cargo_uuid'] ?? null);
        $this->verificarUsuarioGerenciavel($cargo->slug, $usuario, $payloadUsuarioLogado);

        switch ($cargo->slug) {
            case "admin_plataforma":
                // Admin plataforma pode alterar qualquer usuário
                break;

            case "admin_associacao_geral":
                // Só pode alterar usuários da própria associação
                if ($usuario->associacao_uuid != $payloadUsuarioLogado['associacao_uuid']) {
                    throw new AcessoNegadoException('Usuário não pertence à sua associação');
                }
                // Garante que associação atribuída seja da mesma do usuário logado
                if (!empty($data['associacao_uuid'])) {
                    $data['associacao_uuid'] = $payloadUsuarioLogado['associacao_uuid'];
                }
                // Valida horta/chave
                if (!empty($data['horta_uuid'])) {
                    $horta = $this->hortaService->findByUuid($data['horta_uuid'], $payloadUsuarioLogado);
                    if ($horta->associacao_vinculada_uuid != $payloadUsuarioLogado['associacao_uuid']) {
                        throw new AcessoNegadoException('Horta inválida para sua associação');
                    }
                }
                if (!empty($data['chave_uuid'])) {
                    $chave = $this->chaveService->findByUuid($data['chave_uuid'], $payloadUsuarioLogado);
                    $horta = $this->hortaService->findByUuid($chave->horta_uuid, $payloadUsuarioLogado);
                    if ($horta->associacao_vinculada_uuid != $payloadUsuarioLogado['associacao_uuid']) {
                        throw new AcessoNegadoException('Chave inválida para horta da sua associação');
                    }
                }
                break;

            case "admin_horta_geral":
                // Só pode alterar usuários da própria horta
                if ($usuario->horta_uuid != $payloadUsuarioLogado['horta_uuid']) {
                    throw new AcessoNegadoException('Usuário não pertence à sua horta');
                }
                if (!empty($data['horta_uuid']) && $data['horta_uuid'] != $payloadUsuarioLogado['horta_uuid']) {
                    throw new AcessoNegadoException('Não pode alterar para outra horta');
                }
                if (!empty($data['chave_uuid'])) {
                    $chave = $this->chaveService->findByUuid($data['chave_uuid'], $payloadUsuarioLogado);
                    if ($chave->horta_uuid != $payloadUsuarioLogado['horta_uuid']) {
                        throw new AcessoNegadoException('Chave inválida para sua horta');
                    }
                }
                break;

            default:
                throw new AcessoNegadoException('Você não tem permissão para alterar este usuário');
        }

        // Continua validação comum
        v::key('nome_completo', v::stringType()->notEmpty(), false)
            ->key('cpf', v::cpf(), false)
            ->key('email', v::email(), false)
            ->key('senha', v::stringType()->length(6, null), false)
            ->key('dias_ausente', v::intVal()->positive(), false)
            ->key('data_de_nascimento', v::date(), false)
            ->key('taxa_associado_em_centavos', v::intVal()->positive(), false)
            ->key('associacao_uuid', v::uuid(), false)
            ->key('horta_uuid', v::uuid(), false)
            ->key('cargo_uuid', v::uuid(), false)
            ->key('endereco_uuid', v::uuid(), false)
            ->key('chave_uuid', v::uuid(), false)
            ->key('apelido', v::stringType()->notEmpty(), false)
            ->assert($data);

        $guarded = ['uuid', 'usuario_criador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao'];
        foreach ($guarded as $g)
            unset($data[$g]);

        if (!empty($data['senha'])) {
            $data['senha'] = password_hash($data['senha'], PASSWORD_DEFAULT);
        }

        if (!empty($data['cargo_uuid'])) {
            $this->cargoService->findByUuidInternal($data['cargo_uuid']);
        }
        if (!empty($data['associacao_uuid'])) {
            $this->associacaoService->findByUuid($data['associacao_uuid'], $payloadUsuarioLogado);
        }
        if (!empty($data['horta_uuid'])) {
            $this->hortaService->findByUuid($data['horta_uuid'], $payloadUsuarioLogado);
        }
        if (!empty($data['endereco_uuid'])) {
            $this->enderecoService->findByUuid($data['endereco_uuid'], $payloadUsuarioLogado);
        }
        if (!empty($data['chave_uuid'])) {
            $this->chaveService->findByUuid($data['chave_uuid'], $payloadUsuarioLogado);
        }

        $data['usuario_alterador_uuid'] = $uuidUsuarioLogado;

        return $this->garantirCadastroDeCanteirista($this->usuarioRepository->update($usuario, $data), $uuidUsuarioLogado);
    }

    private function ehCargoCanteirista(?string $cargoUuid): bool
    {
        if (empty($cargoUuid)) {
            return false;
        }
        try {
            return $this->cargoService->findByUuidInternal($cargoUuid)->slug === 'canteirista';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Usuário com cargo de canteirista precisa do cadastro em canteiristas (é dele que a tela
     * "Canteiristas", a atribuição de canteiros e as mensalidades partem). Cria se faltar e
     * mantém a horta do cadastro igual à do usuário.
     */
    private function garantirCadastroDeCanteirista(UsuarioModel $usuario, string $uuidUsuarioLogado): UsuarioModel
    {
        if (!$this->ehCargoCanteirista($usuario->cargo_uuid) || empty($usuario->horta_uuid)) {
            return $usuario;
        }

        $canteirista = $this->canteiristaRepository->findByUsuarioUuid($usuario->uuid);
        if (!$canteirista) {
            $this->canteiristaRepository->create([
                'uuid' => Uuid::uuid1()->toString(),
                'horta_uuid' => $usuario->horta_uuid,
                'usuario_uuid' => $usuario->uuid,
                'telefone' => null,
                'ativo' => in_array((string) $usuario->status_de_acesso, ['inativo', 'bloqueado', '0'], true) ? 0 : 1,
                'excluido' => 0,
                'usuario_criador_uuid' => $uuidUsuarioLogado,
                'usuario_alterador_uuid' => $uuidUsuarioLogado,
            ]);
        } elseif ($canteirista->horta_uuid !== $usuario->horta_uuid) {
            $this->canteiristaRepository->update($canteirista->uuid, [
                'horta_uuid' => $usuario->horta_uuid,
                'usuario_alterador_uuid' => $uuidUsuarioLogado,
            ]);
        }

        return $usuario;
    }


    public function delete(string $uuid, string $uuidUsuarioLogado, array $payloadUsuarioLogado): bool
    {
        $usuario = $this->usuarioRepository->findByUuid($uuid);
        if (!$usuario || $usuario->excluido) {
            throw new RecursoNaoEncontradoException('Usuário não encontrado');
        }

        $cargo = $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid']);
        $this->verificarUsuarioGerenciavel($cargo->slug, $usuario, $payloadUsuarioLogado);

        // Canteirista nunca é excluído (histórico de mensalidades e canteiros): só inativado na tela de canteiristas
        if ($this->ehCargoCanteirista($usuario->cargo_uuid) || $this->canteiristaRepository->findByUsuarioUuid($usuario->uuid)) {
            throw new AcessoNegadoException('Canteirista não pode ser excluído. Inative-o na tela de Canteiristas.');
        }

        switch ($cargo->slug) {
            case "admin_plataforma":
                // Pode deletar qualquer usuário
                break;

            case "admin_associacao_geral":
                if ($usuario->associacao_uuid != $payloadUsuarioLogado['associacao_uuid']) {
                    throw new AcessoNegadoException('Usuário não pertence à sua associação');
                }
                break;

            case "admin_horta_geral":
                if ($usuario->horta_uuid != $payloadUsuarioLogado['horta_uuid']) {
                    throw new AcessoNegadoException('Usuário não pertence à sua horta');
                }
                break;

            default:
                throw new AcessoNegadoException('Você não tem permissão para excluir usuários');
        }

        $data = [
            'excluido' => 1,
            'usuario_alterador_uuid' => $uuidUsuarioLogado,
        ];

        return $this->usuarioRepository->delete($usuario, $data);
    }

    // Canteirista edita só o próprio telefone e e-mail (o telefone fica no cadastro de canteirista)
    private function updatePerfilCanteirista(UsuarioModel $usuario, array $data, array $payloadUsuarioLogado): UsuarioModel
    {
        if ($usuario->uuid !== $payloadUsuarioLogado['usuario_uuid']) {
            throw new AcessoNegadoException('Você só pode alterar o seu próprio perfil');
        }

        $camposNaoPermitidos = array_diff(array_keys($data), self::CAMPOS_PERFIL_CANTEIRISTA);
        if (!empty($camposNaoPermitidos)) {
            throw new AcessoNegadoException('Você só pode alterar telefone e e-mail. Para mudar outros dados, fale com o administrador da sua horta');
        }

        v::key('email', v::email(), false)
            ->key('telefone', v::stringType()->notEmpty(), false)
            ->assert($data);

        if (array_key_exists('telefone', $data)) {
            $canteirista = $this->canteiristaRepository->findByUsuarioUuid($usuario->uuid);
            if (!$canteirista) {
                throw new RecursoNaoEncontradoException('Cadastro de canteirista não encontrado');
            }
            $this->canteiristaRepository->update($canteirista->uuid, [
                'telefone' => $data['telefone'],
                'usuario_alterador_uuid' => $usuario->uuid,
            ]);
        }

        if (array_key_exists('email', $data) && $data['email'] !== $usuario->email) {
            $outro = $this->usuarioRepository->findByEmail($data['email']);
            if ($outro && $outro->uuid !== $usuario->uuid) {
                throw new \InvalidArgumentException('Este e-mail já está em uso');
            }
            return $this->usuarioRepository->update($usuario, [
                'email' => $data['email'],
                'usuario_alterador_uuid' => $usuario->uuid,
            ]);
        }

        return $usuario;
    }

    private function verificarCargoAtribuivel(string $cargoLogado, ?string $cargoUuidAtribuido): void
    {
        if (empty($cargoUuidAtribuido) || $cargoLogado === 'admin_plataforma') {
            return;
        }
        $slugAtribuido = $this->cargoService->findByUuidInternal($cargoUuidAtribuido)->slug;
        if (!in_array($slugAtribuido, self::CARGOS_ATRIBUIVEIS[$cargoLogado] ?? [], true)) {
            throw new AcessoNegadoException('Você não pode atribuir este cargo');
        }
    }

    // O admin só altera ou exclui quem tem um cargo que ele poderia atribuir (o próprio perfil sempre pode).
    // Assim o admin de horta não mexe em outro admin, e ninguém mexe em quem está acima dele.
    private function verificarUsuarioGerenciavel(string $cargoLogado, UsuarioModel $usuario, array $payloadUsuarioLogado): void
    {
        if ($cargoLogado === 'admin_plataforma' || $usuario->uuid === $payloadUsuarioLogado['usuario_uuid']) {
            return;
        }
        try {
            $slugDoAlvo = $usuario->cargo_uuid ? $this->cargoService->findByUuidInternal($usuario->cargo_uuid)->slug : null;
        } catch (\Exception $e) {
            $slugDoAlvo = null; // cargo desativado (ex.: dependente)
        }
        if (!in_array($slugDoAlvo, self::CARGOS_ATRIBUIVEIS[$cargoLogado] ?? [], true)) {
            throw new AcessoNegadoException('Você não pode alterar ou excluir um usuário com este cargo');
        }
    }

    /**
     * Internal validation method - get usuario without permission checks
     * Used during create operations for validation
     */
    public function findByUuidForValidation(string $uuid): ?UsuarioModel
    {
        return $this->usuarioRepository->findByUuid($uuid);
    }

}

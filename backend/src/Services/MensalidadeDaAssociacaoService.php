<?php
namespace App\Services;

use App\Exceptions\AcessoNegadoException;
use App\Models\MensalidadeDaAssociacaoModel;
use App\Repositories\MensalidadeDaAssociacaoRepository;
use Respect\Validation\Validator as v;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Ramsey\Uuid\Uuid;

class MensalidadeDaAssociacaoService
{
    // Limite do lançamento em lote (createEmLote)
    private const MAX_MESES_LOTE = 24;

    protected MensalidadeDaAssociacaoRepository $mensalidadeDaAssociacaoRepository;
    protected AssociacaoService $associacaoService;
    protected UsuarioService $usuarioService;
    protected CargoService $cargoService;
    protected HortaService $hortaService;

    public function __construct(MensalidadeDaAssociacaoRepository $mensalidadeDaAssociacaoRepository,
    AssociacaoService $associacaoService,
    CargoService $cargoService,
    UsuarioService $usuarioService,
    HortaService $hortaService){
        $this->mensalidadeDaAssociacaoRepository = $mensalidadeDaAssociacaoRepository;
        $this->associacaoService = $associacaoService;
        $this->usuarioService = $usuarioService;
        $this->cargoService = $cargoService;
        $this->hortaService = $hortaService;
    }

    public function findAllWhere(array $payloadUsuarioLogado): Collection {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        
        switch ($cargo) {
            case 'admin_plataforma':
                return $this->mensalidadeDaAssociacaoRepository->findAllWhere(['excluido' => 0]);
                
            case 'admin_associacao_geral':
                return $this->mensalidadeDaAssociacaoRepository->findAllWhere([
                    'excluido' => 0,
                    'associacao_uuid' => $payloadUsuarioLogado['associacao_uuid']
                ]);
                
            case 'admin_horta_geral':
                $usuarios = $this->usuarioService->findAllWhere($payloadUsuarioLogado)->pluck('uuid')->all();
                return $this->mensalidadeDaAssociacaoRepository->findAllDosUsuarios($usuarios);
                
            case 'canteirista':
            case 'dependente':
                return $this->mensalidadeDaAssociacaoRepository->findAllWhere([
                    'excluido' => 0,
                    'usuario_uuid' => $payloadUsuarioLogado['usuario_uuid']
                ]);
                
            default:
                throw new AcessoNegadoException("Permissão de cargo 0,1,2,3,4 necessária | findAllWhere");
        } 
    }

    public function findByUuid(string $uuid, array $payloadUsuarioLogado): ?MensalidadeDaAssociacaoModel {
        $mensalidadeDaAssociacao = $this->mensalidadeDaAssociacaoRepository->findByUuid($uuid);
        if(!$mensalidadeDaAssociacao || $mensalidadeDaAssociacao->excluido){
            throw new Exception('Mensalidade da Associação não encontrada');
        }
        
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        
        switch ($cargo) {
            case 'admin_plataforma':
                return $mensalidadeDaAssociacao;
                
            case 'admin_associacao_geral':
                if ($mensalidadeDaAssociacao->associacao_uuid !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new AcessoNegadoException("Você não tem permissão para acessar esta mensalidade");
                }
                return $mensalidadeDaAssociacao;
                
            case 'admin_horta_geral':
                $usuario = $this->usuarioService->findByUuid($mensalidadeDaAssociacao->usuario_uuid, $payloadUsuarioLogado);
                if ($usuario->horta_uuid !== $payloadUsuarioLogado['horta_uuid']) {
                    throw new AcessoNegadoException("Você não tem permissão para acessar esta mensalidade");
                }
                return $mensalidadeDaAssociacao;
                
            case 'canteirista':
            case 'dependente':
                if ($mensalidadeDaAssociacao->usuario_uuid !== $payloadUsuarioLogado['usuario_uuid']) {
                    throw new AcessoNegadoException("Você só pode acessar suas próprias mensalidades");
                }
                return $mensalidadeDaAssociacao;
                
            default:
                throw new AcessoNegadoException("Permissão insuficiente | findByUuid");
        }
    }


    public function findByAssociacaoUuid(string $associacaoUuid, array $payloadUsuarioLogado): Collection
    {
        $associacao = $this->associacaoService->findByUuid($associacaoUuid, $payloadUsuarioLogado);
        if (!$associacao || $associacao->excluido) {
            throw new Exception('Associação não encontrada');
        }

        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        
        switch ($cargo) {
            case 'admin_plataforma':
                $mensalidades = $this->mensalidadeDaAssociacaoRepository->findByAssociacaoUuid($associacaoUuid);
                break;
                
            case 'admin_associacao_geral':
                if ($associacaoUuid !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new AcessoNegadoException("Você não tem permissão para acessar mensalidades desta associação");
                }
                $mensalidades = $this->mensalidadeDaAssociacaoRepository->findByAssociacaoUuid($associacaoUuid);
                break;
                
            case 'admin_horta_geral':
                if ($associacaoUuid !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new AcessoNegadoException("Você não tem permissão para acessar mensalidades desta associação");
                }
                $usuarios = $this->usuarioService->findAllWhere($payloadUsuarioLogado);
                $mensalidades = $this->mensalidadeDaAssociacaoRepository->findByAssociacaoUuid($associacaoUuid)
                    ->filter(function($m) use ($usuarios) {
                        return $usuarios->contains('uuid', $m->usuario_uuid);
                    });
                break;
                
            case 'canteirista':
            case 'dependente':
                $mensalidades = $this->mensalidadeDaAssociacaoRepository->findByAssociacaoUuid($associacaoUuid)
                    ->filter(function($m) use ($payloadUsuarioLogado) {
                        return $m->usuario_uuid === $payloadUsuarioLogado['usuario_uuid'];
                    });
                break;
                
            default:
                throw new AcessoNegadoException("Permissão insuficiente | findByAssociacaoUuid");
        }
        
        if ($mensalidades->isEmpty()) {
            throw new Exception('Mensalidades de associação não encontradas');
        }
        return $mensalidades;
    }

    public function findByUsuarioUuid(string $usuarioUuid, array $payloadUsuarioLogado): Collection
    {
        $usuario = $this->usuarioService->findByUuid($usuarioUuid, $payloadUsuarioLogado);
        if (!$usuario || $usuario->excluido) {
            throw new Exception('Usuário não encontrado');
        }

        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        
        switch ($cargo) {
            case 'admin_plataforma':
                $mensalidades = $this->mensalidadeDaAssociacaoRepository->findByUsuarioUuid($usuarioUuid);
                break;
                
            case 'admin_associacao_geral':
                if ($usuario->associacao_uuid !== $payloadUsuarioLogado['associacao_uuid']) {
                    throw new AcessoNegadoException("Você não tem permissão para acessar mensalidades deste usuário");
                }
                $mensalidades = $this->mensalidadeDaAssociacaoRepository->findByUsuarioUuid($usuarioUuid);
                break;
                
            case 'admin_horta_geral':
                if ($usuario->horta_uuid !== $payloadUsuarioLogado['horta_uuid']) {
                    throw new AcessoNegadoException("Você não tem permissão para acessar mensalidades deste usuário");
                }
                $mensalidades = $this->mensalidadeDaAssociacaoRepository->findByUsuarioUuid($usuarioUuid);
                break;
                
            case 'canteirista':
            case 'dependente':
                if ($usuarioUuid !== $payloadUsuarioLogado['usuario_uuid']) {
                    throw new AcessoNegadoException("Você só pode acessar suas próprias mensalidades");
                }
                $mensalidades = $this->mensalidadeDaAssociacaoRepository->findByUsuarioUuid($usuarioUuid);
                break;
                
            default:
                throw new AcessoNegadoException("Permissão insuficiente | findByUsuarioUuid");
        }
        
        if ($mensalidades->isEmpty()) {
            throw new Exception('Mensalidades de associação do usuário não encontradas');
        }
        return $mensalidades;
    }

   public function create(array $data, array $payloadUsuarioLogado): MensalidadeDaAssociacaoModel {
        // Regra de negócio: quem define e cobra a mensalidade do canteirista é a horta.
        // A associação só acompanha (e recebe o repasse); a plataforma não participa.
        $this->assertAdminDaHorta($payloadUsuarioLogado, 'create');

        if (empty($data['usuario_uuid'])) {
            throw new \InvalidArgumentException('Canteirista é obrigatório');
        }
        $this->assertCanteiristaDaHorta($data['usuario_uuid'], $payloadUsuarioLogado);

        // A mensalidade fica no CNPJ da associação a que a horta pertence
        $data['associacao_uuid'] = $payloadUsuarioLogado['associacao_uuid'];

        // Status: ver mapa documentado em MensalidadeDaPlataformaService (0 = aguardando pagamento)
        $data['status'] = $data['status'] ?? 0;
        $data['dias_atraso'] = $data['dias_atraso'] ?? 0;
        foreach (['data_pagamento', 'url_anexo', 'url_recibo'] as $campo) {
            if (array_key_exists($campo, $data) && $data[$campo] === '') $data[$campo] = null;
        }

        v::key('valor_em_centavos', v::intType()->positive())
        ->key('usuario_uuid', v::uuid())
        ->key('associacao_uuid', v::uuid())
        ->key('data_vencimento',  v::date('Y-m-d'))
        ->key('data_pagamento', v::optional(v::date('Y-m-d')), false)
        ->key('status', v::intType()->between(0, 4))
        ->key('dias_atraso', v::intType()->min(0))
        ->key('url_anexo', v::optional(v::url()), false)
        ->key('url_recibo', v::optional(v::url()), false)
        ->check($data);

        if (!empty($data['usuario_uuid'])){
            $this->usuarioService->findByUuid($data['usuario_uuid'], $payloadUsuarioLogado);
        }

        if (!empty($data['associacao_uuid'])){
            $this->associacaoService->findByUuid($data['associacao_uuid'], $payloadUsuarioLogado);
        }

        $guarded = ['uuid', 'usuario_criador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao'];
        foreach ($guarded as $g) unset($data[$g]);

        $data['uuid'] = Uuid::uuid1()->toString();
        $data['usuario_criador_uuid'] =  $payloadUsuarioLogado['usuario_uuid'];
        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return $this->mensalidadeDaAssociacaoRepository->create($data);
    }

    /**
     * Lança várias mensalidades de uma vez: uma por mês, de mes_inicio a mes_fim (YYYY-MM),
     * todas vencendo no dia_vencimento (em meses mais curtos, no último dia do mês).
     * Meses em que o canteirista já tem mensalidade (não cancelada) são pulados.
     *
     * @return array{criadas: MensalidadeDaAssociacaoModel[], meses_ignorados: string[]}
     */
    public function createEmLote(array $data, array $payloadUsuarioLogado): array {
        $this->assertAdminDaHorta($payloadUsuarioLogado, 'create');

        if (empty($data['usuario_uuid'])) {
            throw new \InvalidArgumentException('Canteirista é obrigatório');
        }
        $valor = filter_var($data['valor_em_centavos'] ?? null, FILTER_VALIDATE_INT);
        if (!$valor || $valor <= 0) {
            throw new \InvalidArgumentException('Valor deve ser maior que zero');
        }
        $dia = filter_var($data['dia_vencimento'] ?? null, FILTER_VALIDATE_INT);
        if (!$dia || $dia < 1 || $dia > 31) {
            throw new \InvalidArgumentException('Dia de vencimento deve ser entre 1 e 31');
        }

        $inicio = \DateTimeImmutable::createFromFormat('!Y-m', (string) ($data['mes_inicio'] ?? ''));
        $fim = \DateTimeImmutable::createFromFormat('!Y-m', (string) ($data['mes_fim'] ?? ''));
        if (!$inicio || !$fim || $inicio->format('Y-m') !== $data['mes_inicio'] || $fim->format('Y-m') !== $data['mes_fim']) {
            throw new \InvalidArgumentException('Período inválido: informe mês inicial e final (AAAA-MM)');
        }
        if ($fim < $inicio) {
            throw new \InvalidArgumentException('O mês final não pode ser anterior ao inicial');
        }
        $quantidade = ((int) $fim->format('Y') - (int) $inicio->format('Y')) * 12 + (int) $fim->format('n') - (int) $inicio->format('n') + 1;
        if ($quantidade > self::MAX_MESES_LOTE) {
            throw new \InvalidArgumentException('O período pode ter no máximo ' . self::MAX_MESES_LOTE . ' meses');
        }

        $this->assertCanteiristaDaHorta($data['usuario_uuid'], $payloadUsuarioLogado);
        $usuario = $this->usuarioService->findByUuid($data['usuario_uuid'], $payloadUsuarioLogado);
        if (($usuario->status_de_acesso ?? null) === 'inativo') {
            throw new \InvalidArgumentException('Canteirista inativo não recebe mensalidade');
        }

        $jaLancados = $this->mensalidadeDaAssociacaoRepository->mesesComMensalidade(
            $data['usuario_uuid'], $inicio->format('Y-m-01'), $fim->format('Y-m-t')
        );

        return \Illuminate\Database\Capsule\Manager::connection()->transaction(function () use ($data, $payloadUsuarioLogado, $valor, $dia, $inicio, $quantidade, $jaLancados) {
            $criadas = [];
            $ignorados = [];
            for ($i = 0; $i < $quantidade; $i++) {
                $mes = $inicio->modify("+{$i} month");
                if (in_array($mes->format('Y-m'), $jaLancados, true)) {
                    $ignorados[] = $mes->format('Y-m');
                    continue;
                }
                $vencimento = $mes->setDate((int) $mes->format('Y'), (int) $mes->format('n'), min($dia, (int) $mes->format('t')));
                $criadas[] = $this->mensalidadeDaAssociacaoRepository->create([
                    'uuid' => Uuid::uuid1()->toString(),
                    'usuario_uuid' => $data['usuario_uuid'],
                    'associacao_uuid' => $payloadUsuarioLogado['associacao_uuid'],
                    'valor_em_centavos' => $valor,
                    'data_vencimento' => $vencimento->format('Y-m-d'),
                    'status' => 0,
                    'dias_atraso' => 0,
                    'excluido' => 0,
                    'usuario_criador_uuid' => $payloadUsuarioLogado['usuario_uuid'],
                    'usuario_alterador_uuid' => $payloadUsuarioLogado['usuario_uuid'],
                ]);
            }
            return ['criadas' => $criadas, 'meses_ignorados' => $ignorados];
        });
    }

    public function update(string $uuid, array $data, array $payloadUsuarioLogado): MensalidadeDaAssociacaoModel {
        $mensalidadeDaAssociacao = $this->mensalidadeDaAssociacaoRepository->findByUuid($uuid);
        if(!$mensalidadeDaAssociacao || $mensalidadeDaAssociacao->excluido){
            throw new Exception('Mensalidade da Associação não encontrada');
        }
        
        $this->assertAdminDaHorta($payloadUsuarioLogado, 'update');
        $this->assertCanteiristaDaHorta($mensalidadeDaAssociacao->usuario_uuid, $payloadUsuarioLogado);
        // A mensalidade não muda de associação nem de canteirista
        unset($data['associacao_uuid'], $data['usuario_uuid']);

        v::key('valor_em_centavos', v::intType()->positive(), false)
        ->key('usuario_uuid', v::uuid(), false)
        ->key('associacao_uuid', v::uuid(), false)
        ->key('data_vencimento',  v::date('Y-m-d'), false)
        ->key('data_pagamento', v::optional(v::date('Y-m-d')), false)
        ->key('status', v::intType()->between(0, 4), false)
        ->key('dias_atraso', v::intType()->min(0), false)
        ->key('url_anexo', v::optional(v::url()), false)
        ->key('url_recibo', v::optional(v::url()), false)
        ->check($data);

        if (!empty($data['usuario_uuid'])){
            $this->usuarioService->findByUuid($data['usuario_uuid'], $payloadUsuarioLogado);
        }

        if (!empty($data['associacao_uuid'])){
            $this->associacaoService->findByUuid($data['associacao_uuid'], $payloadUsuarioLogado);
        }

        $guarded = ['uuid', 'usuario_criador_uuid', 'data_de_criacao', 'data_de_ultima_alteracao', 'excluido'];
        foreach ($guarded as $g) unset($data[$g]);

        $data['usuario_alterador_uuid'] = $payloadUsuarioLogado['usuario_uuid'];

        return $this->mensalidadeDaAssociacaoRepository->update($mensalidadeDaAssociacao, $data);
    }

    public function delete(string $uuid, array $payloadUsuarioLogado): bool {
        $mensalidadeDaAssociacao = $this->mensalidadeDaAssociacaoRepository->findByUuid($uuid);
        if (!$mensalidadeDaAssociacao || $mensalidadeDaAssociacao->excluido) {
            throw new Exception('Mensalidade da Associação não encontrada');
        }
        
        $this->assertAdminDaHorta($payloadUsuarioLogado, 'delete');
        $this->assertCanteiristaDaHorta($mensalidadeDaAssociacao->usuario_uuid, $payloadUsuarioLogado);

        $data = [
            'excluido' => 1,
            'usuario_alterador_uuid' => $payloadUsuarioLogado['usuario_uuid'],
        ];
        
        return $this->mensalidadeDaAssociacaoRepository->delete($mensalidadeDaAssociacao, $data);
    }
 

    private function assertAdminDaHorta(array $payloadUsuarioLogado, string $acao): void
    {
        if ($this->getCargoSlug($payloadUsuarioLogado) !== 'admin_horta_geral' || empty($payloadUsuarioLogado['horta_uuid'])) {
            throw new AcessoNegadoException("Só o administrador da horta define e altera a mensalidade dos canteiristas | {$acao}");
        }
    }

    private function assertCanteiristaDaHorta(string $usuarioUuid, array $payloadUsuarioLogado): void
    {
        $usuario = $this->usuarioService->findByUuid($usuarioUuid, $payloadUsuarioLogado);
        if (!$usuario || $usuario->horta_uuid !== $payloadUsuarioLogado['horta_uuid']) {
            throw new AcessoNegadoException('Este canteirista não é da sua horta');
        }
    }

    private function getCargoSlug(array $payloadUsuarioLogado): string
    {
        return $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid'])->slug;
    } 
}

<?php

namespace App\Services;

use App\Exceptions\AcessoNegadoException;
use App\Exceptions\RecursoNaoEncontradoException;
use App\Models\PagamentoModel;
use App\Repositories\PagamentoRepository;
use App\Repositories\CanteiristaRepository;
use App\Repositories\HortaRepository;
use App\Repositories\MensalidadeDaAssociacaoRepository;
use App\Repositories\MensalidadeDaPlataformaRepository;
use App\Repositories\UsuarioRepository;
use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Quem pode o quê:
 * - admin_plataforma: todos os pagamentos.
 * - admin_associacao_geral: pagamentos das mensalidades da sua associação e dos canteiristas das hortas dela.
 * - admin_horta_geral: pagamentos dos canteiristas da sua horta.
 * - canteirista: só consulta os próprios pagamentos.
 * Todo pagamento é de uma mensalidade: não existe pagamento avulso (outros recebimentos vão para o caixa).
 * Registrar e estornar seguem assertPodeLancarPagamento.
 * Falta de permissão lança AcessoNegadoException (403).
 */
class PagamentoService
{
    // Códigos de status das mensalidades (docs/db/README.md)
    private const STATUS_AGUARDANDO = 0;
    private const STATUS_PAGO = 1;
    private const STATUS_COMPENSADO = 2;
    private const STATUS_CANCELADO = 3;


    private PagamentoRepository $repository;
    private CanteiristaRepository $CanteiristaRepository;
    private HortaRepository $hortaRepository;
    private CargoService $cargoService;

    public function __construct(
        PagamentoRepository $repository,
        CanteiristaRepository $CanteiristaRepository,
        HortaRepository $hortaRepository,
        CargoService $cargoService,
        private MensalidadeDaAssociacaoRepository $mensalidadeDaAssociacaoRepository,
        private MensalidadeDaPlataformaRepository $mensalidadeDaPlataformaRepository,
        private UsuarioRepository $usuarioRepository,
        private FinanceiroDaHortaService $financeiroDaHortaService
    ) {
        $this->repository = $repository;
        $this->CanteiristaRepository = $CanteiristaRepository;
        $this->hortaRepository = $hortaRepository;
        $this->cargoService = $cargoService;
    }

    public function findAll(array $payloadUsuarioLogado)
    {
        switch ($this->getCargoSlug($payloadUsuarioLogado)) {
            case 'admin_plataforma':
                return $this->repository->findAll();

            case 'admin_associacao_geral':
                return $this->repository->findAllDaAssociacao(
                    $payloadUsuarioLogado['associacao_uuid'],
                    $this->hortasDoEscopo($payloadUsuarioLogado)
                );

            case 'admin_horta_geral':
                return $this->repository->findAllDasHortas($this->hortasDoEscopo($payloadUsuarioLogado));

            case 'canteirista':
                return $this->repository->findAllDoUsuario($payloadUsuarioLogado['usuario_uuid']);

            default:
                throw new AcessoNegadoException('Você não tem permissão para ver os pagamentos');
        }
    }

    /**
     * Registra o pagamento de uma mensalidade em aberto e a quita, tudo na mesma transação.
     * $data: mensalidade_tipo (associacao|plataforma), mensalidade_uuid, valor, forma_pagamento,
     *        data_pagamento (opcional, padrão hoje), observacao (opcional)
     */
    public function registrarPagamentoDeMensalidade(array $data, array $payloadUsuarioLogado): PagamentoModel
    {
        $tipo = $data['mensalidade_tipo'] ?? null;
        if (!in_array($tipo, ['associacao', 'plataforma'], true)) {
            throw new InvalidArgumentException('Tipo de mensalidade inválido (associacao ou plataforma)');
        }
        if (empty($data['mensalidade_uuid'])) {
            throw new InvalidArgumentException('Mensalidade é obrigatória');
        }
        if (!is_numeric($data['valor'] ?? null) || $data['valor'] <= 0) {
            throw new InvalidArgumentException('Valor deve ser maior que zero');
        }
        if (!in_array($data['forma_pagamento'] ?? null, ['dinheiro', 'pix'], true)) {
            throw new InvalidArgumentException('Forma de pagamento deve ser dinheiro ou pix');
        }
        $dataPagamento = $data['data_pagamento'] ?? date('Y-m-d');
        $dataValida = \DateTime::createFromFormat('!Y-m-d', (string) $dataPagamento);
        if (!$dataValida || $dataValida->format('Y-m-d') !== $dataPagamento) {
            throw new InvalidArgumentException('Data do pagamento inválida (use AAAA-MM-DD)');
        }
        if ($dataPagamento > date('Y-m-d')) {
            throw new InvalidArgumentException('Data do pagamento não pode ser no futuro');
        }

        $usuarioLogado = $payloadUsuarioLogado['usuario_uuid'];

        return DB::connection()->transaction(function () use ($data, $tipo, $dataPagamento, $usuarioLogado, $payloadUsuarioLogado) {
            $mensalidade = $this->buscarMensalidadeParaAtualizar($tipo, $data['mensalidade_uuid']);
            $this->assertPodeLancarPagamento($tipo, $mensalidade, $payloadUsuarioLogado);

            $status = (int) $mensalidade->status;
            if ($status === self::STATUS_PAGO || $status === self::STATUS_COMPENSADO) {
                throw new InvalidArgumentException('Esta mensalidade já está paga. Para lançar de novo, estorne o pagamento anterior.');
            }
            if ($status === self::STATUS_CANCELADO) {
                throw new InvalidArgumentException('Mensalidade cancelada não pode receber pagamento');
            }
            if ($this->repository->findAtivoPorMensalidade($tipo, $mensalidade->uuid)) {
                throw new InvalidArgumentException('Esta mensalidade já tem um pagamento registrado. Para lançar de novo, estorne o pagamento anterior.');
            }

            $canteirista = $tipo === 'associacao'
                ? $this->CanteiristaRepository->findByUsuarioUuid($mensalidade->usuario_uuid)
                : null;

            $pagamento = $this->repository->create([
                'carteirista_uuid' => $canteirista?->uuid,
                'mensalidade_uuid' => $mensalidade->uuid,
                'mensalidade_tipo' => $tipo,
                'valor' => $data['valor'],
                'forma_pagamento' => $data['forma_pagamento'],
                'data_pagamento' => $dataPagamento,
                'observacao' => $data['observacao'] ?? null,
                'excluido' => 0,
                'usuario_criador_uuid' => $usuarioLogado,
                'usuario_alterador_uuid' => $usuarioLogado,
            ]);

            $mensalidade->update([
                'status' => self::STATUS_PAGO,
                'data_pagamento' => $dataPagamento,
                'usuario_alterador_uuid' => $usuarioLogado,
            ]);

            // Mensalidade do canteirista é receita da horta: entra no caixa da horta
            if ($tipo === 'associacao') {
                $canteiristaUsuario = $this->usuarioRepository->findByUuid($mensalidade->usuario_uuid);
                $vencimento = \DateTime::createFromFormat('!Y-m-d', substr((string) $mensalidade->data_vencimento, 0, 10));
                $this->financeiroDaHortaService->registrarEntradaDeMensalidade(
                    $payloadUsuarioLogado['horta_uuid'],
                    $pagamento->uuid,
                    (int) round(((float) $data['valor']) * 100),
                    $dataPagamento,
                    sprintf(
                        'Mensalidade de %s%s',
                        $canteiristaUsuario?->nome_completo ?: 'canteirista',
                        $vencimento ? ' (vencimento ' . $vencimento->format('d/m/Y') . ')' : ''
                    ),
                    $usuarioLogado
                );
            }

            return $this->repository->findByUuid($pagamento->uuid);
        });
    }

    /**
     * Estorno: exclusão lógica do pagamento. Se ele quitava uma mensalidade, ela volta para em aberto.
     */
    public function estornar(string $uuid, array $payloadUsuarioLogado): void
    {
        $usuarioLogado = $payloadUsuarioLogado['usuario_uuid'];

        DB::connection()->transaction(function () use ($uuid, $usuarioLogado, $payloadUsuarioLogado) {
            $pagamento = $this->repository->findByUuid($uuid);
            if (!$pagamento) {
                throw new RecursoNaoEncontradoException('Pagamento não encontrado');
            }

            $mensalidade = null;
            if ($pagamento->mensalidade_tipo) {
                $mensalidade = $this->buscarMensalidadeParaAtualizar($pagamento->mensalidade_tipo, $pagamento->mensalidade_uuid);
                $this->assertPodeLancarPagamento($pagamento->mensalidade_tipo, $mensalidade, $payloadUsuarioLogado);
            } else {
                // Pagamento avulso não existe mais (migration 17 desativou os antigos)
                throw new RecursoNaoEncontradoException('Pagamento não encontrado');
            }

            $pagamento->update(['excluido' => 1, 'usuario_alterador_uuid' => $usuarioLogado]);
            $this->financeiroDaHortaService->estornarEntradaDePagamento($pagamento->uuid, $usuarioLogado);

            $mensalidade?->update([
                'status' => self::STATUS_AGUARDANDO,
                'data_pagamento' => null,
                'usuario_alterador_uuid' => $usuarioLogado,
            ]);
        });
    }

    private function buscarMensalidadeParaAtualizar(string $tipo, string $mensalidadeUuid): Model
    {
        $mensalidade = $tipo === 'associacao'
            ? $this->mensalidadeDaAssociacaoRepository->findByUuidParaAtualizar($mensalidadeUuid)
            : $this->mensalidadeDaPlataformaRepository->findByUuidParaAtualizar($mensalidadeUuid);

        if (!$mensalidade || $mensalidade->excluido) {
            throw new RecursoNaoEncontradoException('Mensalidade não encontrada');
        }
        return $mensalidade;
    }

    // plataforma: só o admin da plataforma (associação paga à plataforma).
    // associacao: só o admin da horta do canteirista — é a horta que cobra o canteirista.
    private function assertPodeLancarPagamento(string $tipo, Model $mensalidade, array $payloadUsuarioLogado): void
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);

        $permitido = match ($tipo) {
            'plataforma' => $cargo === 'admin_plataforma',
            'associacao' => $cargo === 'admin_horta_geral'
                && !empty($payloadUsuarioLogado['horta_uuid'])
                && $this->usuarioRepository->findByUuid($mensalidade->usuario_uuid)?->horta_uuid === $payloadUsuarioLogado['horta_uuid'],
        };

        if (!$permitido) {
            throw new AcessoNegadoException('Você não tem permissão para lançar ou estornar pagamento desta mensalidade');
        }
    }

    // cargo_slug vem no JWT; tokens emitidos antes dessa mudança não têm, então busca pelo cargo_uuid
    private function getCargoSlug(array $payloadUsuarioLogado): string
    {
        return $payloadUsuarioLogado['cargo_slug']
            ?? $this->cargoService->findByUuidInternal($payloadUsuarioLogado['cargo_uuid'])->slug;
    }

    public function findByUuid(string $uuid, array $payloadUsuarioLogado)
    {
        $pagamento = $this->repository->findByUuid($uuid);
        if (!$pagamento) {
            throw new InvalidArgumentException('Pagamento não encontrado');
        }

        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        if ($cargo === 'canteirista') {
            if ($pagamento->Canteirista?->usuario_uuid !== $payloadUsuarioLogado['usuario_uuid']) {
                throw new InvalidArgumentException('Pagamento não encontrado');
            }
            return $pagamento;
        }

        $this->verificarCanteiristaNoEscopo($pagamento->Canteirista, $payloadUsuarioLogado);
        return $pagamento;
    }

    private function verificarCanteiristaNoEscopo($Canteirista, array $payloadUsuarioLogado): void
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);
        if ($cargo === 'admin_plataforma') return;

        if (!$Canteirista || !in_array($Canteirista->horta_uuid, $this->hortasDoEscopo($payloadUsuarioLogado), true)) {
            throw new AcessoNegadoException('Este canteirista não é da sua associação ou horta');
        }
    }

    // Hortas que o admin enxerga: a própria (admin de horta) ou todas da associação (admin de associação).
    private function hortasDoEscopo(array $payloadUsuarioLogado): array
    {
        $cargo = $this->getCargoSlug($payloadUsuarioLogado);

        if ($cargo === 'admin_horta_geral') {
            return array_filter([$payloadUsuarioLogado['horta_uuid'] ?? null]);
        }
        if ($cargo === 'admin_associacao_geral') {
            return $this->hortaRepository->findAllWhere([
                'associacao_vinculada_uuid' => $payloadUsuarioLogado['associacao_uuid'],
                'excluido' => 0,
            ])->pluck('uuid')->all();
        }
        return [];
    }
}

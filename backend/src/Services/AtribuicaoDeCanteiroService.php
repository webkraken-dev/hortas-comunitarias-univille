<?php

namespace App\Services;

use App\Models\CanteiristaModel;
use App\Models\CanteiroEUsuarioModel;
use App\Models\CanteiroModel;
use Exception;
use Illuminate\Database\Capsule\Manager as DB;
use Ramsey\Uuid\Uuid;

/**
 * Único ponto que liga e desliga canteirista de canteiro.
 *
 * - O vínculo vigente fica em canteiros_e_usuarios (data_inicio = dia em que o canteirista assumiu;
 *   ao sair, ativo = 0 e data_fim preenchida, o que guarda o histórico do canteiro).
 * - É a única tabela de vínculo canteiro x canteirista, e este serviço (chamado pela edição do canteiro
 *   e pela inativação do canteirista) é o único que escreve nela.
 * - Cada canteiro tem no máximo um canteirista; com canteirista fica "Ocupado", sem fica "Disponível".
 *
 * Quem chama já validou permissão e escopo (horta) de quem está logado.
 */
class AtribuicaoDeCanteiroService
{
    public const STATUS_OCUPADO = 'Ocupado';
    public const STATUS_DISPONIVEL = 'Disponível';

    /** Vínculo vigente do canteiro (ou null se está livre). */
    public function vinculoAtual(string $canteiroUuid): ?CanteiroEUsuarioModel
    {
        return CanteiroEUsuarioModel::where('canteiro_uuid', $canteiroUuid)
            ->where('ativo', 1)
            ->where('excluido', 0)
            ->orderByDesc('data_inicio')
            ->first();
    }

    /** Canteirista (cadastro) do vínculo vigente do canteiro. */
    public function canteiristaAtual(string $canteiroUuid): ?CanteiristaModel
    {
        $vinculo = $this->vinculoAtual($canteiroUuid);
        if (!$vinculo) {
            return null;
        }
        return CanteiristaModel::where('usuario_uuid', $vinculo->usuario_uuid)->where('excluido', 0)->first();
    }

    /**
     * Define o canteirista do canteiro. null libera o canteiro.
     * Se for o mesmo canteirista, só ajusta a data em que assumiu.
     */
    public function atribuir(CanteiroModel $canteiro, ?string $canteiristaUuid, ?string $dataInicio, string $usuarioLogadoUuid): void
    {
        $dataInicio = $dataInicio ?: date('Y-m-d');
        $data = \DateTime::createFromFormat('Y-m-d', $dataInicio);
        if (!$data || $data->format('Y-m-d') !== $dataInicio) {
            throw new \InvalidArgumentException('Data em que o canteirista assumiu é inválida');
        }

        $canteirista = null;
        if ($canteiristaUuid) {
            $canteirista = CanteiristaModel::where('uuid', $canteiristaUuid)->where('excluido', 0)->first();
            if (!$canteirista) {
                throw new Exception('Canteirista não encontrado');
            }
            if (!$canteirista->ativo) {
                throw new \InvalidArgumentException('Canteirista inativo não pode receber canteiro');
            }
            if ($canteirista->horta_uuid !== $canteiro->horta_uuid) {
                throw new \InvalidArgumentException('O canteirista precisa ser da mesma horta do canteiro');
            }
            if (empty($canteirista->usuario_uuid)) {
                throw new Exception('Canteirista sem usuário vinculado');
            }
        }

        DB::connection()->transaction(function () use ($canteiro, $canteirista, $dataInicio, $usuarioLogadoUuid) {
            $atual = $this->vinculoAtual($canteiro->uuid);

            // Mesmo canteirista: só corrige a data em que assumiu
            if ($atual && $canteirista && $atual->usuario_uuid === $canteirista->usuario_uuid) {
                if (substr((string) $atual->data_inicio, 0, 10) !== $dataInicio) {
                    $atual->update(['data_inicio' => $dataInicio, 'usuario_alterador_uuid' => $usuarioLogadoUuid]);
                }
                $this->definirStatus($canteiro, self::STATUS_OCUPADO, $usuarioLogadoUuid);
                return;
            }

            $this->encerrarVinculos($canteiro->uuid, $usuarioLogadoUuid);

            if (!$canteirista) {
                $this->definirStatus($canteiro, self::STATUS_DISPONIVEL, $usuarioLogadoUuid);
                return;
            }

            // Mesmo canteirista voltando com a mesma data: reaproveita a linha (chave única canteiro + usuário + data_inicio)
            $existente = CanteiroEUsuarioModel::where('canteiro_uuid', $canteiro->uuid)
                ->where('usuario_uuid', $canteirista->usuario_uuid)
                ->where('data_inicio', $dataInicio)
                ->first();

            if ($existente) {
                $existente->update([
                    'ativo' => 1, 'excluido' => 0, 'data_fim' => null,
                    'usuario_alterador_uuid' => $usuarioLogadoUuid,
                ]);
            } else {
                CanteiroEUsuarioModel::create([
                    'uuid' => Uuid::uuid1()->toString(),
                    'canteiro_uuid' => $canteiro->uuid,
                    'usuario_uuid' => $canteirista->usuario_uuid,
                    'tipo_vinculo' => 1,
                    'data_inicio' => $dataInicio,
                    'percentual_responsabilidade' => 100,
                    'ativo' => 1,
                    'excluido' => 0,
                    'usuario_criador_uuid' => $usuarioLogadoUuid,
                    'usuario_alterador_uuid' => $usuarioLogadoUuid,
                ]);
            }

            $this->definirStatus($canteiro, self::STATUS_OCUPADO, $usuarioLogadoUuid);
        });
    }

    /** Libera todos os canteiros do canteirista (usado ao inativá-lo). Devolve quantos foram liberados. */
    public function liberarCanteirosDoCanteirista(CanteiristaModel $canteirista, string $usuarioLogadoUuid): int
    {
        if (empty($canteirista->usuario_uuid)) {
            return 0;
        }

        $canteiros = CanteiroEUsuarioModel::where('usuario_uuid', $canteirista->usuario_uuid)
            ->where('ativo', 1)->where('excluido', 0)
            ->pluck('canteiro_uuid')->unique()->values();

        foreach ($canteiros as $canteiroUuid) {
            $canteiro = CanteiroModel::find($canteiroUuid);
            if ($canteiro) {
                $this->atribuir($canteiro, null, null, $usuarioLogadoUuid);
            }
        }

        return $canteiros->count();
    }

    private function encerrarVinculos(string $canteiroUuid, string $usuarioLogadoUuid): void
    {
        CanteiroEUsuarioModel::where('canteiro_uuid', $canteiroUuid)
            ->where('ativo', 1)
            ->where('excluido', 0)
            ->update([
                'ativo' => 0,
                'data_fim' => date('Y-m-d'),
                'usuario_alterador_uuid' => $usuarioLogadoUuid,
            ]);
    }

    private function definirStatus(CanteiroModel $canteiro, string $status, string $usuarioLogadoUuid): void
    {
        // "Em Preparo" continua valendo para canteiro livre; só "Ocupado" volta a "Disponível"
        if ($status === self::STATUS_DISPONIVEL && $canteiro->status !== self::STATUS_OCUPADO) {
            return;
        }
        if ($canteiro->status !== $status) {
            $canteiro->update(['status' => $status, 'usuario_alterador_uuid' => $usuarioLogadoUuid]);
        }
    }
}

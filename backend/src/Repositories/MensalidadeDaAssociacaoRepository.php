<?php

namespace App\Repositories;

use App\Models\MensalidadeDaAssociacaoModel;
use Illuminate\Database\Eloquent\Collection;

class MensalidadeDaAssociacaoRepository
{
    protected MensalidadeDaAssociacaoModel $mensalidadeDaAssociacaoModel;

    public function __construct(MensalidadeDaAssociacaoModel $mensalidadeDaAssociacaoModel) {
        $this->mensalidadeDaAssociacaoModel = $mensalidadeDaAssociacaoModel;
    }

    public function findAllWhere(array $conditions): Collection
    {
        return $this->mensalidadeDaAssociacaoModel->where($conditions)->get();
    }

    public function findAllDosUsuarios(array $usuarioUuids): Collection
    {
        return $this->mensalidadeDaAssociacaoModel
            ->whereIn('usuario_uuid', $usuarioUuids)
            ->where('excluido', 0)
            ->get();
    }

    // SELECT ... FOR UPDATE: segura a linha até o fim da transação, para dois pagamentos
    // simultâneos da mesma mensalidade não passarem os dois pela checagem de duplicidade
    public function findByUuidParaAtualizar(string $uuid): ?MensalidadeDaAssociacaoModel
    {
        return $this->mensalidadeDaAssociacaoModel->newQuery()->where('uuid', $uuid)->lockForUpdate()->first();
    }

    public function findByUuid(string $uuid): ?MensalidadeDaAssociacaoModel
    {
        return $this->mensalidadeDaAssociacaoModel->find($uuid);
    }

    public function findByUsuarioUuid(string $usuarioUuid): Collection
    {
        $registros = $this->mensalidadeDaAssociacaoModel
        ->where("usuario_uuid", $usuarioUuid)
        ->where("excluido", 0)
        ->get();

        return $registros;
    }

    public function findByAssociacaoUuid(string $associacaoUuid): Collection
    {
        $registros = $this->mensalidadeDaAssociacaoModel
        ->where("associacao_uuid", $associacaoUuid)
        ->where("excluido", 0)
        ->get();

        return $registros;
    }

    // Em aberto = aguardando pagamento (0) ou em atraso (4); viram canceladas (3). Devolve quantas mudaram.
    public function cancelarEmAbertoDoUsuario(string $usuarioUuid, string $usuarioAlteradorUuid): int
    {
        return $this->mensalidadeDaAssociacaoModel->newQuery()
            ->where('usuario_uuid', $usuarioUuid)
            ->where('excluido', 0)
            ->whereIn('status', [0, 4])
            ->update(['status' => 3, 'usuario_alterador_uuid' => $usuarioAlteradorUuid]);
    }

    // Meses (YYYY-MM) em que o usuário já tem mensalidade não cancelada, para o lançamento em lote não duplicar
    public function mesesComMensalidade(string $usuarioUuid, string $de, string $ate): array
    {
        return $this->mensalidadeDaAssociacaoModel->newQuery()
            ->where('usuario_uuid', $usuarioUuid)
            ->where('excluido', 0)
            ->where('status', '!=', 3)
            ->whereBetween('data_vencimento', [$de, $ate])
            ->pluck('data_vencimento')
            ->map(fn($d) => substr((string) $d, 0, 7))
            ->unique()
            ->values()
            ->all();
    }

    public function create(array $data): MensalidadeDaAssociacaoModel
    {
        return $this->mensalidadeDaAssociacaoModel->create($data);
    }

    public function update(MensalidadeDaAssociacaoModel $mensalidadeDaAssociacao, array $data): ?MensalidadeDaAssociacaoModel
    {
        $mensalidadeDaAssociacao->update($data);
        return $mensalidadeDaAssociacao;
    }

    public function delete(MensalidadeDaAssociacaoModel $mensalidadeDaAssociacao, array $data): bool
    {
        $mensalidadeDaAssociacao->fill($data);
        return $mensalidadeDaAssociacao->save();
    }
}

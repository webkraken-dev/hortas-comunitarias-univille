<?php

namespace App\Repositories;

use App\Models\FinanceiroDaAssociacaoModel;
use Illuminate\Database\Eloquent\Collection;

class FinanceiroDaAssociacaoRepository
{
    private const COM_CATEGORIA = ['categoria:uuid,nome,tipo,cor'];

    protected FinanceiroDaAssociacaoModel $financeiroDaAssociacaoModel;

    public function __construct(FinanceiroDaAssociacaoModel $financeiroDaAssociacaoModel) {
        $this->financeiroDaAssociacaoModel = $financeiroDaAssociacaoModel;
    }

    public function findAllWhere(array $conditions): Collection
    {
        return $this->financeiroDaAssociacaoModel
            ->with(self::COM_CATEGORIA)
            ->where($conditions)
            ->orderBy('data_do_lancamento', 'desc')
            ->orderBy('data_de_criacao', 'desc')
            ->get();
    }

    public function findByUuid(string $uuid): ?FinanceiroDaAssociacaoModel
    {
        return $this->financeiroDaAssociacaoModel->with(self::COM_CATEGORIA)->find($uuid);
    }

    public function findByAssociacaoUuid(string $associacaoUuid): Collection
    {
        return $this->findAllWhere(['associacao_uuid' => $associacaoUuid, 'excluido' => 0]);
    }

    public function create(array $data): FinanceiroDaAssociacaoModel
    {
        return $this->financeiroDaAssociacaoModel->create($data)->load(self::COM_CATEGORIA);
    }

    public function update(FinanceiroDaAssociacaoModel $financeiroDaAssociacao, array $data): ?FinanceiroDaAssociacaoModel
    {
        $financeiroDaAssociacao->update($data);
        return $financeiroDaAssociacao->load(self::COM_CATEGORIA);
    }

    public function delete(FinanceiroDaAssociacaoModel $financeiroDaAssociacao, array $data): bool
    {
        $financeiroDaAssociacao->fill($data);
        return $financeiroDaAssociacao->save();
    }
}

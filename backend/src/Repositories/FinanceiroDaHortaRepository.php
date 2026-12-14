<?php

namespace App\Repositories;

use App\Models\FinanceiroDaHortaModel;
use Illuminate\Database\Eloquent\Collection;

class FinanceiroDaHortaRepository
{
    // Nome e tipo da categoria vão junto: quem só consulta o caixa (canteirista, associação)
    // não tem acesso às categorias da horta
    private const COM_CATEGORIA = ['categoria:uuid,nome,tipo,cor'];

    protected FinanceiroDaHortaModel $financeiroDaHortaModel;

    public function __construct(FinanceiroDaHortaModel $financeiroDaHortaModel) {
        $this->financeiroDaHortaModel = $financeiroDaHortaModel;
    }

    public function findAllWhere(array $conditions): Collection
    {
        return $this->financeiroDaHortaModel
            ->with(self::COM_CATEGORIA)
            ->where($conditions)
            ->orderBy('data_do_lancamento', 'desc')
            ->orderBy('data_de_criacao', 'desc')
            ->get();
    }

    public function findAllDasHortas(array $hortasUuids): Collection
    {
        return $this->financeiroDaHortaModel
            ->with(self::COM_CATEGORIA)
            ->whereIn('horta_uuid', $hortasUuids)
            ->where('excluido', 0)
            ->orderBy('data_do_lancamento', 'desc')
            ->orderBy('data_de_criacao', 'desc')
            ->get();
    }

    public function findByUuid(string $uuid): ?FinanceiroDaHortaModel
    {
        return $this->financeiroDaHortaModel->with(self::COM_CATEGORIA)->find($uuid);
    }

    public function findAtivoPorPagamento(string $pagamentoUuid): ?FinanceiroDaHortaModel
    {
        return $this->financeiroDaHortaModel
            ->where('pagamento_uuid', $pagamentoUuid)
            ->where('excluido', 0)
            ->first();
    }

    public function create(array $data): FinanceiroDaHortaModel
    {
        $financeiro = $this->financeiroDaHortaModel->create($data);
        return $financeiro->load(self::COM_CATEGORIA);
    }

    public function findByHortaUuid(string $hortaUuid): Collection
    {
        return $this->findAllWhere(['horta_uuid' => $hortaUuid, 'excluido' => 0]);
    }

    public function update(FinanceiroDaHortaModel $financeiroHorta, array $data): ?FinanceiroDaHortaModel
    {
        $financeiroHorta->update($data);
        return $financeiroHorta->load(self::COM_CATEGORIA);
    }

    public function delete(FinanceiroDaHortaModel $financeiroHorta, array $data): bool
    {
        $financeiroHorta->fill($data);
        return $financeiroHorta->save();
    }
}

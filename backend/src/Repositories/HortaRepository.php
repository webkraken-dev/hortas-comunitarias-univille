<?php

namespace App\Repositories;

use App\Models\CanteiroModel;
use App\Models\HortaModel;
use Illuminate\Database\Eloquent\Collection;

class HortaRepository
{
    protected HortaModel $hortaModel;

    public function __construct(HortaModel $hortaModel)
    {
        $this->hortaModel = $hortaModel;
    }

    public function findAllWhere(array $conditions): Collection
    {
        return $this->hortaModel->where($conditions)->get();
    }

    public function findAllForListing(array $conditions): Collection
    {
        return $this->hortaModel
            ->with(['endereco', 'associacao', 'administrador', 'tesoureiro'])
            ->withCount([
                'canteiros as canteiros_count' => function ($query) {
                    $query->where('excluido', 0);
                }
            ])
            ->where($conditions)
            ->get();
    }

    public function countCanteirosTotal(?array $hortaUuids = null): int
    {
        if ($hortaUuids !== null && count($hortaUuids) === 0) {
            return 0;
        }

        $query = CanteiroModel::query()
            ->where('canteiros.excluido', 0)
            ->whereHas('horta', function ($q) {
                $q->where('excluido', 0);
            });

        if ($hortaUuids !== null && count($hortaUuids) > 0) {
            $query->whereIn('horta_uuid', $hortaUuids);
        }

        return $query->count();
    }

    public function countCanteirosPorHorta(string $hortaUuid): int
    {
        return CanteiroModel::query()
            ->where('excluido', 0)
            ->where('horta_uuid', $hortaUuid)
            ->whereHas('horta', function ($q) {
                $q->where('excluido', 0);
            })
            ->count();
    }

    public function findByUuid(string $uuid): ?HortaModel
    {
        return $this->hortaModel->find($uuid);
    }
    
    public function create(array $data): HortaModel
    {
        return $this->hortaModel->create($data);
    }
    
    public function update(HortaModel $horta, array $data): HortaModel
    {
        $horta->update($data);
        return $horta;
    }

    public function delete(HortaModel $horta, array $data): bool
    {
        return $horta->update($data) !== false;
    }
}


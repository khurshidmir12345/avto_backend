<?php

namespace App\Repositories;

use App\Enums\ElonStatus;
use App\Models\MoshinaElon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class MoshinaElonRepository
{
    public function __construct(
        private readonly MoshinaElon $model
    ) {}

    public function getFilteredQuery(array $filters = []): Builder
    {
        $query = $this->model->newQuery()
            ->with(['user:id,name,phone,telegram_username', 'category:id,name,slug,icon', 'images'])
            ->where('holati', ElonStatus::Active->value)
            ->latest();

        return $this->applyFilters($query, $filters);
    }

    public function paginate(Builder $query, int $perPage = null): LengthAwarePaginator
    {
        $perPage ??= config('moshina_elon.per_page', 15);

        return $query->paginate(min($perPage, config('moshina_elon.per_page_max', 50)));
    }

    public function findWithRelations(int $id, array $relations = ['user:id,name,phone', 'images']): ?MoshinaElon
    {
        return $this->model->with($relations)->find($id);
    }

    /**
     * Xarita uchun: faqat koordinatasi bor faol e'lonlar, berilgan to'rtburchak ichida.
     * Har biri uchun faqat birinchi rasm (thumb) yuklanadi.
     *
     * @param  array{min_lat: float, max_lat: float, min_lng: float, max_lng: float}|null  $bbox
     */
    public function getMapQuery(array $filters, ?array $bbox): Builder
    {
        $query = $this->model->newQuery()
            ->select([
                'id', 'marka', 'model', 'yil', 'probeg', 'narx', 'valyuta', 'rang',
                'shahar', 'latitude', 'longitude', 'location_approx', 'created_at',
            ])
            ->with(['images' => fn ($q) => $q->orderBy('sort_order')->limit(1)])
            ->where('holati', ElonStatus::Active->value)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->latest();

        if ($bbox !== null) {
            $query->whereBetween('latitude', [$bbox['min_lat'], $bbox['max_lat']])
                ->whereBetween('longitude', [$bbox['min_lng'], $bbox['max_lng']]);
        }

        return $this->applyFilters($query, $filters);
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        $filterMap = [
            'category_id' => fn ($v) => $query->where('category_id', $v),
            'marka' => fn ($v) => $query->where('marka', $v),
            'model' => fn ($v) => $query->where('model', $v),
            'shahar' => fn ($v) => $query->where('shahar', $v),
            'yoqilgi_turi' => fn ($v) => $query->where('yoqilgi_turi', $v),
            'narx_min' => fn ($v) => $query->where('narx', '>=', $v),
            'narx_max' => fn ($v) => $query->where('narx', '<=', $v),
            'yil_min' => fn ($v) => $query->where('yil', '>=', $v),
            'yil_max' => fn ($v) => $query->where('yil', '<=', $v),
        ];

        foreach ($filterMap as $key => $callback) {
            if (isset($filters[$key]) && $filters[$key] !== null && $filters[$key] !== '') {
                $callback($filters[$key]);
            }
        }

        // Search: marka va model bo'yicha qisman qidiruv (LIKE)
        if (! empty($filters['search'])) {
            $search = '%' . addcslashes($filters['search'], '%_\\') . '%';
            $query->where(function (Builder $q) use ($search) {
                $q->where('marka', 'like', $search)
                    ->orWhere('model', 'like', $search);
            });
        }

        return $query;
    }
}

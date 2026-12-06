<?php

namespace App\Services;

use App\Enums\ElonStatus;
use App\Jobs\DeleteElonFromTelegramChannelJob;
use App\Jobs\SendElonToTelegramChannelJob;
use App\Jobs\SendElonToUserChannelsJob;
use App\Models\ElonPrice;
use App\Models\MoshinaElon;
use App\Models\User;
use App\Repositories\MoshinaElonRepository;
use App\Services\Geo\CityGeocoder;
use Illuminate\Support\Facades\DB;

class MoshinaElonService
{
    public function __construct(
        private readonly MoshinaElonRepository $repository,
        private readonly CarImageService $carImageService,
        private readonly BalanceService $balanceService,
        private readonly CityGeocoder $geocoder
    ) {}

    public function create(User $user, array $data): MoshinaElon
    {
        $elon = DB::transaction(function () use ($user, $data) {
            $price = ElonPrice::getElonCreatePrice();
            $this->balanceService->addDebit(
                $user,
                $price,
                'E\'lon uchun yechildi'
            );

            $imageIds = $data['image_ids'] ?? [];
            unset($data['image_ids']);
            $data = $this->normalizeLocation($data);

            $elon = $user->moshinaElons()->create($data);

            if (!empty($imageIds)) {
                $this->carImageService->attachToCar($elon, $imageIds, $user->id);
            }

            return $elon->load('images');
        });

        if ($elon->images->isNotEmpty()) {
            SendElonToTelegramChannelJob::dispatch($elon->id)->delay(now()->addSeconds(5));
            SendElonToUserChannelsJob::dispatch($elon->id)->delay(now()->addSeconds(10));
        }

        return $elon;
    }

    public function update(MoshinaElon $elon, array $data): MoshinaElon
    {
        $oldStatus = $elon->holati;
        $elon->update($this->normalizeLocation($data, $elon));

        $newStatus = $elon->holati;
        if ($oldStatus !== $newStatus && in_array($newStatus, [ElonStatus::Sold->value, ElonStatus::Inactive->value])) {
            DeleteElonFromTelegramChannelJob::dispatch($elon->id);
        }

        return $elon->fresh();
    }

    public function delete(MoshinaElon $elon): void
    {
        DeleteElonFromTelegramChannelJob::dispatch($elon->id);
        $elon->delete();
    }

    /**
     * Foydalanuvchi joyni xaritadan tanlagan bo'lsa — u aniq joy hisoblanadi.
     * Tanlamagan bo'lsa (masalan, eski ilova versiyasi) — shahar nomidan taxminiy joy olinadi.
     */
    private function normalizeLocation(array $data, ?MoshinaElon $existing = null): array
    {
        if (array_key_exists('latitude', $data) && $data['latitude'] !== null) {
            $data['location_approx'] = false;

            return $data;
        }

        $hasExactLocation = $existing && $existing->latitude !== null && ! $existing->location_approx;
        $shahar = $data['shahar'] ?? null;

        if (! $hasExactLocation && $shahar !== null && ($existing === null || $shahar !== $existing->shahar || $existing->latitude === null)) {
            $point = $this->geocoder->geocode($shahar);
            if ($point !== null) {
                $data['latitude'] = $point['lat'];
                $data['longitude'] = $point['lng'];
                $data['location_approx'] = true;
            }
        }

        return $data;
    }
}

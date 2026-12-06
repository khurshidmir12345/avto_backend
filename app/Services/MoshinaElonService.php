<?php

namespace App\Services;

use App\Enums\ElonStatus;
use App\Exceptions\DuplicateElonException;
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
        $data['marka'] = trim(preg_replace('/\s+/u', ' ', $data['marka']));

        // Pul yechilishidan oldin: shu mashina allaqachon joylanganmi?
        $existing = $this->findDuplicate($user, $data);
        if ($existing !== null) {
            throw new DuplicateElonException($existing);
        }

        if (empty($data['shahar']) && isset($data['latitude'], $data['longitude'])) {
            $data['shahar'] = $this->geocoder->nearestName((float) $data['latitude'], (float) $data['longitude']);
        }
        if (empty($data['rang'])) {
            $data['rang'] = $this->guessColor($data['tavsif'] ?? null);
        }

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
     * Bir xil mashina: shu foydalanuvchining faol e'loni, nomi, yili va probegi bir xil.
     * Narx hisobga olinmaydi — narxni o'zgartirib qayta joylash ham takror.
     */
    private function findDuplicate(User $user, array $data): ?MoshinaElon
    {
        $name = mb_strtolower(trim($data['marka'] . ' ' . ($data['model'] ?? '')));

        return $user->moshinaElons()
            ->where('holati', ElonStatus::Active->value)
            ->where('yil', $data['yil'])
            ->where('probeg', $data['probeg'])
            ->whereRaw("LOWER(TRIM(CONCAT(marka, ' ', COALESCE(model, '')))) = ?", [$name])
            ->latest()
            ->first();
    }

    /**
     * Izohdagi rang so'zidan ("oq, gaz-benzin, avtomat") mashina rangini topadi —
     * xaritadagi belgi shu rangda chiziladi.
     */
    private function guessColor(?string $text): ?string
    {
        $colors = [
            'Oq' => ['oq', 'oqrang', 'beliy', 'belaya', 'white'],
            'Qora' => ['qora', 'cherniy', 'chernaya', 'black'],
            'Kumush' => ['kumush', 'kumushrang', 'serebro', 'serebristiy', 'silver'],
            'Kulrang' => ['kulrang', 'seriy', 'mokriy', 'asfalt', 'grey', 'gray'],
            'Qizil' => ['qizil', 'krasniy', 'vishnya', 'bordo', 'red'],
            "Ko'k" => ['kok', 'havorang', 'moviy', 'siniy', 'goluboy', 'blue'],
            'Yashil' => ['yashil', 'zeleniy', 'green'],
            'Sariq' => ['sariq', 'jeltiy', 'oltin', 'oltinrang'],
            'Jigarrang' => ['jigarrang', 'korichneviy', 'shokolad'],
            'Bej' => ['bej', 'bejeviy', 'qaymoqrang'],
        ];
        $words = explode(' ', CityGeocoder::normalize((string) $text));
        foreach ($words as $word) {
            foreach ($colors as $name => $variants) {
                if (in_array($word, array_map([CityGeocoder::class, 'normalize'], $variants), true)) {
                    return $name;
                }
            }
        }

        return null;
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

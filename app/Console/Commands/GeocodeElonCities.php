<?php

namespace App\Console\Commands;

use App\Models\MoshinaElon;
use App\Services\Geo\CityGeocoder;
use Illuminate\Console\Command;

/**
 * Koordinatasi yo'q eski e'lonlarga shahar nomidan taxminiy joy qo'yadi (xarita bo'sh qolmasligi uchun).
 */
class GeocodeElonCities extends Command
{
    protected $signature = 'elonlar:geocode-cities {--dry-run : Faqat natijani ko\'rsatadi, bazaga yozmaydi}';

    protected $description = "Koordinatasi yo'q e'lonlarga shahar nomidan taxminiy joy qo'yadi";

    public function handle(CityGeocoder $geocoder): int
    {
        $found = 0;
        $missing = [];

        MoshinaElon::query()
            ->whereNull('latitude')
            ->select(['id', 'shahar'])
            ->chunkById(200, function ($elons) use ($geocoder, &$found, &$missing) {
                foreach ($elons as $elon) {
                    $point = $geocoder->geocode($elon->shahar);
                    if ($point === null) {
                        $missing[] = "#{$elon->id} {$elon->shahar}";
                        continue;
                    }
                    $found++;
                    if (! $this->option('dry-run')) {
                        MoshinaElon::whereKey($elon->id)->update([
                            'latitude' => $point['lat'],
                            'longitude' => $point['lng'],
                            'location_approx' => true,
                        ]);
                    }
                }
            });

        $this->info("Joy topildi: {$found}");
        if ($missing !== []) {
            $this->warn('Topilmadi (' . count($missing) . '): ' . implode(', ', $missing));
        }

        return self::SUCCESS;
    }
}

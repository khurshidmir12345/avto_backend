<?php

namespace App\Services\Geo;

/**
 * Erkin yozilgan "shahar" matnidan taxminiy koordinata topadi (oflayn, tashqi API'siz).
 * Avval tuman/shahar, keyin viloyat markazi bo'yicha moslaydi.
 * Natija taxminiy — e'lon xaritada "location_approx" bilan belgilanadi.
 */
class CityGeocoder
{
    /**
     * [nomlar (variantlar), lat, lng] — aniqroq joylar (tumanlar) ro'yxat boshida.
     */
    private const PLACES = [
        // Farg'ona viloyati
        [['bogdod'], 40.5070, 71.2180],
        [['dangara'], 40.5840, 70.9130],
        [['toshloq', 'yakatut'], 40.4770, 71.7670],
        [['buvayda', 'ibrat'], 40.6320, 71.0750],
        [['qoshtepa', 'langar'], 40.4300, 71.6000],
        [['quva'], 40.5220, 72.0720],
        [['rishton'], 40.3570, 71.2840],
        [['beshariq'], 40.4360, 70.6110],
        [['oltiariq'], 40.3910, 71.4740],
        [['uchkoprik'], 40.5300, 71.0600],
        [['yozyovon'], 40.6600, 71.7100],
        [['quvasoy'], 40.2970, 71.9800],
        [['margilon', 'margelan'], 40.4710, 71.7240],
        [['qoqon', 'quqon', 'kokand', 'kokon'], 40.5280, 70.9430],
        // Andijon viloyati
        [['marhamat'], 40.4950, 72.3220],
        [['qorasuv', 'karasu'], 40.7240, 72.8860],
        [['shahrihon', 'shahrhon'], 40.7120, 72.0570],
        [['asaka'], 40.6410, 72.2390],
        [['honobod', 'xonobod'], 40.8000, 73.0000],
        [['baliqchi'], 40.8700, 71.8600],
        [['pahtaobod'], 40.9300, 72.5000],
        [['jalaquduq'], 40.7200, 72.6500],
        [['qorgontepa'], 40.7300, 72.7600],
        // Namangan viloyati
        [['chust'], 41.0020, 71.2370],
        [['pop'], 40.8740, 71.1100],
        [['kosonsoy'], 41.2570, 71.5480],
        [['uchqorgon'], 41.1100, 72.0800],
        [['chortoq'], 41.0690, 71.8230],
        [['yangiqorgon'], 41.1900, 71.7300],
        [['uychi'], 41.0800, 71.9200],
        [['toraqorgon', 'turaqorgon'], 41.0000, 71.5100],
        // Samarqand viloyati
        [['chelak'], 39.9200, 66.8600],
        [['ishtihon'], 39.9660, 66.4860],
        [['urgut'], 39.4020, 67.2430],
        [['kattaqorgon'], 39.8990, 66.2560],
        // Qashqadaryo viloyati
        [['yakabog', 'yakabod'], 38.9770, 66.6810],
        [['shahrisabz'], 39.0580, 66.8340],
        [['kitob'], 39.1200, 66.8800],
        [['guzor'], 38.6200, 66.2500],
        // Surxondaryo viloyati
        [['sherobod'], 37.6680, 67.0020],
        [['sariosiyo'], 38.4100, 67.9500],
        [['denov'], 38.2700, 67.8900],
        [['boysun'], 38.2000, 67.2000],
        // Toshkent viloyati shaharlari
        [['angren'], 41.0170, 70.1440],
        [['chirchiq'], 41.4690, 69.5820],
        [['olmaliq'], 40.8440, 69.5980],
        // Viloyat markazlari (eng oxirida — umumiy moslik)
        [['andijon', 'andijan'], 40.7830, 72.3440],
        [['fargona', 'fergana'], 40.3840, 71.7860],
        [['namangan'], 40.9980, 71.6720],
        [['toshkent', 'tashkent'], 41.3110, 69.2400],
        [['samarqand', 'samarkand'], 39.6540, 66.9760],
        [['buhoro', 'buxoro', 'bukhara'], 39.7670, 64.4230],
        [['navoiy', 'navoi'], 40.1030, 65.3740],
        [['qashqadaryo', 'qarshi'], 38.8610, 65.7890],
        [['surhondaryo', 'termiz'], 37.2240, 67.2780],
        [['horazm', 'urganch'], 41.5500, 60.6310],
        [['qoraqalpogiston', 'nukus'], 42.4610, 59.6100],
        [['jizzah', 'jizah'], 40.1160, 67.8420],
        [['sirdaryo', 'guliston'], 40.4900, 68.7840],
    ];

    private const CYRILLIC = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'ғ' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo',
        'ж' => 'j', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'қ' => 'q', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ў' => 'o',
        'ф' => 'f', 'х' => 'h', 'ҳ' => 'h', 'ц' => 's', 'ч' => 'ch', 'ш' => 'sh', 'ъ' => '', 'ь' => '',
        'ы' => 'i', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    ];

    /**
     * @return array{lat: float, lng: float}|null
     */
    public function geocode(?string $text): ?array
    {
        $haystack = ' ' . self::normalize((string) $text) . ' ';
        if (trim($haystack) === '') {
            return null;
        }

        foreach (self::PLACES as [$names, $lat, $lng]) {
            foreach ($names as $name) {
                $needle = self::normalize($name);
                // So'z boshida mos kelsin: "qoqon" → "qoqonda", lekin "pop" → "popov" emas
                if (preg_match('/\b' . preg_quote($needle, '/') . '(?:da|ga|dan|lik|liq|\b)/u', $haystack)) {
                    return ['lat' => $lat, 'lng' => $lng];
                }
            }
        }

        return null;
    }

    /** To'g'ri yozilishi oddiy bosh harfdan farq qiladigan nomlar. */
    private const LABELS = [
        'bogdod' => "Bog'dod", 'dangara' => "Dang'ara", 'toshloq' => 'Toshloq', 'qoshtepa' => "Qo'shtepa",
        'uchkoprik' => "Uchko'prik", 'margilon' => "Marg'ilon", 'qoqon' => "Qo'qon", 'honobod' => 'Xonobod',
        'pahtaobod' => 'Paxtaobod', 'qorgontepa' => "Qo'rg'ontepa", 'uchqorgon' => "Uchqo'rg'on",
        'yangiqorgon' => "Yangiqo'rg'on", 'toraqorgon' => "To'raqo'rg'on", 'ishtihon' => 'Ishtixon',
        'kattaqorgon' => "Kattaqo'rg'on", 'yakabog' => "Yakkabog'", 'guzor' => "G'uzor", 'fargona' => "Farg'ona",
        'buhoro' => 'Buxoro', 'qashqadaryo' => 'Qarshi', 'surhondaryo' => 'Termiz', 'horazm' => 'Urganch',
        'qoraqalpogiston' => 'Nukus', 'jizzah' => 'Jizzax', 'sirdaryo' => 'Guliston',
    ];

    /**
     * Koordinataga eng yaqin shahar/tuman nomi (e'londagi "shahar" uchun).
     */
    public function nearestName(float $lat, float $lng): string
    {
        $best = null;
        $bestDistance = INF;
        foreach (self::PLACES as [$names, $placeLat, $placeLng]) {
            // Taxminiy masofa (km): bu kenglikda 1° uzunlik ≈ 85 km
            $distance = hypot(($lat - $placeLat) * 111, ($lng - $placeLng) * 85);
            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $best = $names[0];
            }
        }

        return self::LABELS[$best] ?? ucfirst((string) $best);
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, self::CYRILLIC);
        // Apostroflar: oʻ, g', o` ...
        $text = preg_replace("/[ʻʼ'`‘’ʹ]/u", '', $text);
        // x/h aralash yoziladi (shaxar/shahar, buxoro/buhoro)
        $text = str_replace('x', 'h', $text);
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text);
        // Ikki harf bitta: yakkatut → yakatut
        $text = preg_replace('/([a-z])\1+/', '$1', $text);

        return trim($text);
    }
}

<?php
declare(strict_types=1);

namespace Meridian\Domain;

/**
 * Kleine Städteliste für den Stadt-Modus: Ein ungefährer Browser-Standort wird auf die nächste
 * Stadt gerundet; die Koordinaten selbst werden nicht gespeichert.
 */
final class Cities
{
    public const LIST = [
        ['Berlin', 'DE', 52.52, 13.40], ['Hamburg', 'DE', 53.55, 9.99], ['München', 'DE', 48.14, 11.58],
        ['Köln', 'DE', 50.94, 6.96], ['Frankfurt am Main', 'DE', 50.11, 8.68], ['Stuttgart', 'DE', 48.78, 9.18],
        ['Düsseldorf', 'DE', 51.23, 6.78], ['Leipzig', 'DE', 51.34, 12.37], ['Dortmund', 'DE', 51.51, 7.47],
        ['Bremen', 'DE', 53.08, 8.80], ['Dresden', 'DE', 51.05, 13.74], ['Hannover', 'DE', 52.37, 9.73],
        ['Nürnberg', 'DE', 49.45, 11.08], ['Freiburg', 'DE', 47.99, 7.85], ['Rostock', 'DE', 54.09, 12.10],
        ['Kiel', 'DE', 54.32, 10.14], ['Erfurt', 'DE', 50.98, 11.03], ['Mainz', 'DE', 50.00, 8.27],
        ['Saarbrücken', 'DE', 49.24, 6.99], ['Magdeburg', 'DE', 52.13, 11.62], ['Potsdam', 'DE', 52.40, 13.06],
        ['Wien', 'AT', 48.21, 16.37], ['Graz', 'AT', 47.07, 15.44], ['Zürich', 'CH', 47.38, 8.54],
        ['Genf', 'CH', 46.20, 6.14], ['Amsterdam', 'NL', 52.37, 4.90], ['Brüssel', 'BE', 50.85, 4.35],
        ['Paris', 'FR', 48.86, 2.35], ['Lyon', 'FR', 45.76, 4.84], ['London', 'GB', 51.51, -0.13],
        ['Dublin', 'IE', 53.35, -6.26], ['Madrid', 'ES', 40.42, -3.70], ['Barcelona', 'ES', 41.39, 2.17],
        ['Lissabon', 'PT', 38.72, -9.14], ['Mailand', 'IT', 45.46, 9.19], ['Rom', 'IT', 41.90, 12.50],
        ['Kopenhagen', 'DK', 55.68, 12.57], ['Stockholm', 'SE', 59.33, 18.07], ['Oslo', 'NO', 59.91, 10.75],
        ['Helsinki', 'FI', 60.17, 24.94], ['Warschau', 'PL', 52.23, 21.01], ['Prag', 'CZ', 50.08, 14.44],
        ['Budapest', 'HU', 47.50, 19.04], ['Istanbul', 'TR', 41.01, 28.98], ['Dubai', 'AE', 25.20, 55.27],
        ['New York', 'US', 40.71, -74.01], ['Chicago', 'US', 41.88, -87.63], ['San Francisco', 'US', 37.77, -122.42],
        ['Toronto', 'CA', 43.65, -79.38], ['Mexiko-Stadt', 'MX', 19.43, -99.13], ['São Paulo', 'BR', -23.55, -46.63],
        ['Buenos Aires', 'AR', -34.60, -58.38], ['Bogotá', 'CO', 4.71, -74.07], ['Lagos', 'NG', 6.52, 3.38],
        ['Nairobi', 'KE', -1.29, 36.82], ['Kapstadt', 'ZA', -33.92, 18.42], ['Mumbai', 'IN', 19.08, 72.88],
        ['Bengaluru', 'IN', 12.97, 77.59], ['Singapur', 'SG', 1.35, 103.82], ['Shanghai', 'CN', 31.23, 121.47],
        ['Tokio', 'JP', 35.68, 139.69], ['Seoul', 'KR', 37.57, 126.98], ['Sydney', 'AU', -33.87, 151.21],
    ];

    /** Nächste Stadt (max. 150 km), sonst null. */
    public static function nearest(float $lat, float $lng): ?array
    {
        $best = null;
        $bestKm = 150.0;
        foreach (self::LIST as [$name, $country, $clat, $clng]) {
            $km = self::distanceKm($lat, $lng, $clat, $clng);
            if ($km < $bestKm) {
                $bestKm = $km;
                $best = ['city' => $name, 'country' => $country, 'lat' => $clat, 'lng' => $clng];
            }
        }
        return $best;
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1.0, sqrt($a)));
    }
}

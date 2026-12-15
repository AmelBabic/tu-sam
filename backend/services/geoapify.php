<?php
// Dohvatanje lokacija pogodnih za seminare preko Geoapify Places API-ja

const GEOAPIFY_KATEGORIJE = [
    'accommodation.hotel'               => 'hotel',
    'education.university'              => 'university',
    'education.college'                 => 'college',
    'activity.events_venue'             => 'events_venue',
    'activity.community_center'         => 'community_centre',
    'entertainment.culture.theatre'     => 'theatre',
    'entertainment.culture.arts_centre' => 'arts_centre',
];

// Vraća niz lokacija u krugu $radius metara oko tačke (isti format kao overpass_venues),
// ili null ako ključ nije postavljen ili API ne odgovara
function geoapify_venues(float $lat, float $lng, int $radius, string $gradFallback = '', int $timeout = 10): ?array {
    $config = require __DIR__ . '/../config.php';
    $kljuc = $config['geoapify_key'] ?? '';
    if ($kljuc === '') {
        return null;
    }

    // Pazi: Geoapify traži redoslijed lon,lat (obrnuto od uobičajenog)
    $url = (getenv('GEOAPIFY_URL') ?: 'https://api.geoapify.com/v2/places') . '?' . http_build_query([
        'categories' => implode(',', array_keys(GEOAPIFY_KATEGORIJE)),
        'filter'     => "circle:$lng,$lat,$radius",
        'bias'       => "proximity:$lng,$lat",
        'limit'      => 100,
        'apiKey'     => $kljuc,
    ]);
    $kontekst = stream_context_create(['http' => [
        'timeout'       => $timeout,
        'ignore_errors' => true,
    ]]);

    $odgovor = @file_get_contents($url, false, $kontekst);
    if ($odgovor === false) {
        error_log('Geoapify: nema odgovora (timeout ili mreža)');
        return null;
    }
    $podaci = json_decode($odgovor, true);
    if (!is_array($podaci) || !isset($podaci['features'])) {
        error_log('Geoapify: ' . substr($odgovor, 0, 200)); // npr. pogrešan ključ
        return null;
    }

    $lokacije = [];
    foreach ($podaci['features'] as $f) {
        $p = $f['properties'] ?? [];
        if (empty($p['name']) || !isset($p['lat'], $p['lon'])) {
            continue; // preskoči objekte bez imena ili koordinata
        }

        // Prva kategorija koju tražimo postaje opis (hotel, university...)
        $opis = '';
        foreach ($p['categories'] ?? [] as $kat) {
            if (isset(GEOAPIFY_KATEGORIJE[$kat])) {
                $opis = GEOAPIFY_KATEGORIJE[$kat];
                break;
            }
        }

        // Geoapify koristi OpenStreetMap, pa iz izvornih podataka uzimamo isti osm_id
        // kao Overpass. Tako se ista lokacija iz oba izvora ne duplira.
        $raw = $p['datasource']['raw'] ?? [];
        $tip = ['n' => 1, 'node' => 1, 'w' => 2, 'way' => 2, 'r' => 3, 'relation' => 3][$raw['osm_type'] ?? ''] ?? null;
        $osmId = ($tip && isset($raw['osm_id'])) ? $tip * 10000000000 + abs((int) $raw['osm_id']) : null;

        $lokacije[] = [
            'naziv'  => $p['name'],
            'opis'   => $opis,
            'adresa' => trim(($p['street'] ?? '') . ' ' . ($p['housenumber'] ?? '')),
            'grad'   => $p['city'] ?? $gradFallback,
            'lat'    => (float) $p['lat'],
            'lng'    => (float) $p['lon'],
            'osm_id' => $osmId,
        ];
    }
    return $lokacije;
}
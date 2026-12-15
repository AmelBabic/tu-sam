<?php
// Dohvatanje lokacija pogodnih za seminare s OpenStreetMapa (Overpass API)

const OVERPASS_SERVERI = [
    'https://overpass-api.de/api/interpreter',
    'https://overpass.kumi.systems/api/interpreter',
    'https://overpass.private.coffee/api/interpreter',
];

// Vraća niz lokacija u krugu $radius metara oko tačke,
// ili null ako nijedan server trenutno ne radi
function overpass_venues(float $lat, float $lng, int $radius, string $gradFallback = '', int $timeout = 20): ?array {
    $oko = "around:$radius,$lat,$lng";
    $upit = "[out:json][timeout:$timeout];
(
  nwr[\"tourism\"=\"hotel\"]($oko);
  nwr[\"amenity\"~\"conference_centre|events_venue|university|college|theatre|arts_centre\"]($oko);
);
out center tags;";

    $kontekst = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => "User-Agent: TuSam-studentski-projekat\r\n"
                         . "Content-Type: application/x-www-form-urlencoded\r\n",
        'content'       => http_build_query(['data' => $upit]),
        'timeout'       => $timeout,
        'ignore_errors' => true, // da dobijemo tekst greške umjesto samo false
    ]]);

    // OVERPASS_URL služi samo za testiranje s lažnim serverom
    $serveri = getenv('OVERPASS_URL') ? [getenv('OVERPASS_URL')] : OVERPASS_SERVERI;

    $podaci = null;
    foreach ($serveri as $server) {
        $odgovor = @file_get_contents($server, false, $kontekst);
        $podaci = $odgovor === false ? null : json_decode($odgovor, true);
                if ($odgovor === false) {
            error_log("Overpass ($server): nema odgovora (timeout ili mreža)");
        }
        if (is_array($podaci) && isset($podaci['elements'])) {
            break;
        }
        if ($odgovor !== false) {
            
            // Overpass greške dolaze kao HTML, zapiši samo tekst u log
            $tekst = trim(preg_replace('/\s+/', ' ', strip_tags($odgovor)));
            error_log("Overpass ($server): " . substr($tekst, 0, 200));
        }
        $podaci = null;
    }
    if ($podaci === null) {
        return null;
    }

    $lokacije = [];
    foreach ($podaci['elements'] as $el) {
        $t = $el['tags'] ?? [];
        $naziv = $t['name'] ?? null;
        $elLat = $el['lat'] ?? $el['center']['lat'] ?? null;
        $elLng = $el['lon'] ?? $el['center']['lon'] ?? null;
        if (!$naziv || $elLat === null || $elLng === null) {
            continue; // preskoči objekte bez imena ili koordinata
        }

        $lokacije[] = [
            'naziv'  => $naziv,
            'opis'   => $t['tourism'] ?? $t['amenity'] ?? '',
            'adresa' => trim(($t['addr:street'] ?? '') . ' ' . ($t['addr:housenumber'] ?? '')),
            'grad'   => $t['addr:city'] ?? $gradFallback,
            'lat'    => (float) $elLat,
            'lng'    => (float) $elLng,
            // node/way/relation mogu imati isti broj, pa dodajemo prefiks
            'osm_id' => ['node' => 1, 'way' => 2, 'relation' => 3][$el['type']] * 10000000000 + $el['id'],
        ];
    }
    return $lokacije;
}
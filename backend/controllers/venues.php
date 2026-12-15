<?php
require_once __DIR__ . '/../services/geoapify.php';
require_once __DIR__ . '/../services/overpass.php';

// Čita i provjerava lat, lng i radius (u metrima) iz niza
function read_coords(array $src, int $maxRadius): array {
    $lat = $src['lat'] ?? null;
    $lng = $src['lng'] ?? null;
    $radius = (int) ($src['radius'] ?? 1000);
    if (!is_numeric($lat) || $lat < -90 || $lat > 90 || !is_numeric($lng) || $lng < -180 || $lng > 180) {
        json_response(['error' => 'Neispravne koordinate'], 422);
    }
    return [(float) $lat, (float) $lng, max(100, min($radius, $maxRadius))];
}

// Lokacije iz baze u krugu $radius metara, sortirane po udaljenosti
function venues_near(float $lat, float $lng, int $radius): array {
    // Grubi pravougaonik prvo (koristi index na lat, lng), pa tačna udaljenost Haversine formulom
    $dLat = $radius / 111320;
    $dLng = $radius / (111320 * cos(deg2rad($lat)));

    $stmt = db()->prepare(
        'SELECT *, ROUND(6371000 * ACOS(LEAST(1,
             COS(RADIANS(:lat1)) * COS(RADIANS(lat)) * COS(RADIANS(lng) - RADIANS(:lng1))
           + SIN(RADIANS(:lat2)) * SIN(RADIANS(lat))
         ))) AS udaljenost_m
         FROM venues
         WHERE lat BETWEEN :latMin AND :latMax AND lng BETWEEN :lngMin AND :lngMax
         HAVING udaljenost_m <= :radius
         ORDER BY udaljenost_m
         LIMIT 50'
    );
    $stmt->execute([
        'lat1' => $lat, 'lng1' => $lng, 'lat2' => $lat,
        'latMin' => $lat - $dLat, 'latMax' => $lat + $dLat,
        'lngMin' => $lng - $dLng, 'lngMax' => $lng + $dLng,
        'radius' => $radius,
    ]);
    return $stmt->fetchAll();
}

// Upisuje lokaciju ako je nova. Vraća true ako je dodana.
function save_venue(array $l, int $userId): bool {
    if ($l['osm_id'] === null) {
        // Bez osm_id prepoznajemo duplikat po imenu i blizini (~50 m)
        $stmt = db()->prepare(
            'SELECT id FROM venues WHERE naziv = ? AND ABS(lat - ?) < 0.0005 AND ABS(lng - ?) < 0.0005'
        );
        $stmt->execute([$l['naziv'], $l['lat'], $l['lng']]);
        if ($stmt->fetch()) {
            return false;
        }
    }

    $stmt = db()->prepare(
        'INSERT INTO venues (naziv, opis, adresa, grad, lat, lng, osm_id, created_by)
         VALUES (:naziv, :opis, :adresa, :grad, :lat, :lng, :osm_id, :created_by)
         ON DUPLICATE KEY UPDATE lat = VALUES(lat), lng = VALUES(lng)'
    );
    $stmt->execute($l + ['created_by' => $userId]);
    return $stmt->rowCount() === 1; // 1 = novi red, 2 = ažuriran postojeći, 0 = bez promjene
}

// GET /venues/nearby?lat=..&lng=..&radius=..
function nearby_venues(): void {
    require_auth();
    [$lat, $lng, $radius] = read_coords($_GET, 10000);
    json_response(venues_near($lat, $lng, $radius));
}

// POST /venues/import  {"lat": .., "lng": .., "radius": ..}
// Svježe lokacije: Geoapify, ako ne radi Overpass, a u svakom slučaju vraća sve iz baze
function import_venues(): void {
    $user = require_auth();
    [$lat, $lng, $radius] = read_coords(json_body(), 3000); // veći krug je sporiji i troši više

    $izvor = 'baza';
    $lokacije = geoapify_venues($lat, $lng, $radius);
    if ($lokacije !== null) {
        $izvor = 'geoapify';
    } else {
        $lokacije = overpass_venues($lat, $lng, $radius, '', 20);
        if ($lokacije !== null) {
            $izvor = 'overpass';
        }
    }

    $novih = 0;
    foreach ($lokacije ?? [] as $l) {
        if (save_venue($l, (int) $user['id'])) {
            $novih++;
        }
    }

    json_response([
        'izvor'  => $izvor, // 'baza' = vanjski API-ji ne rade, vraćamo samo spremljeno
        'novih'  => $novih,
        'venues' => venues_near($lat, $lng, $radius),
    ]);
}
<?php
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

// GET /venues/nearby?lat=..&lng=..&radius=..
function nearby_venues(): void {
    require_auth();
    [$lat, $lng, $radius] = read_coords($_GET, 10000);
    json_response(venues_near($lat, $lng, $radius));
}

// POST /venues/import  {"lat": .., "lng": .., "radius": ..}
// Povuče lokacije s OpenStreetMapa, upiše nove u bazu i vrati sve u blizini
function import_venues(): void {
    $user = require_auth();
    [$lat, $lng, $radius] = read_coords(json_body(), 3000); // veći krug opterećuje Overpass

    $lokacije = overpass_venues($lat, $lng, $radius, '', 15);
    $novih = 0;

    if ($lokacije !== null) {
        $stmt = db()->prepare(
            'INSERT INTO venues (naziv, opis, adresa, grad, lat, lng, osm_id, created_by)
             VALUES (:naziv, :opis, :adresa, :grad, :lat, :lng, :osm_id, :created_by)
             ON DUPLICATE KEY UPDATE naziv = VALUES(naziv), lat = VALUES(lat), lng = VALUES(lng)'
        );
        foreach ($lokacije as $l) {
            $l['created_by'] = $user['id'];
            $stmt->execute($l);
            if ($stmt->rowCount() === 1) { // 1 = novi red, 2 = ažuriran postojeći
                $novih++;
            }
        }
    }

    json_response([
        'osm_dostupan' => $lokacije !== null, // false = Overpass ne radi, vraćamo samo ono što već imamo
        'novih'        => $novih,
        'venues'       => venues_near($lat, $lng, $radius),
    ]);
}
<?php
// Jednokratno: povuci lokacije u Zenici (Geoapify, a ako ne radi Overpass) i ispiši INSERT naredbe
// Pokretanje: php backend/database/osm_seed.php > backend/database/seed.sql
require __DIR__ . '/../services/geoapify.php';
require __DIR__ . '/../services/overpass.php';

// Centar Zenice (Univerzitet u Zenici), krug od 4 km
$lokacije = geoapify_venues(44.19917, 17.90194, 4000, 'Zenica', 20);

// Overpass zna biti zauzet, pa pokušavamo više puta sa sve dužom pauzom
foreach ([0, 5, 15, 30] as $pauza) {
    if ($lokacije !== null) {
        break;
    }
    fwrite(STDERR, $pauza ? "Serveri zauzeti, čekam {$pauza}s...\n" : "Geoapify ne radi, probam Overpass...\n");
    sleep($pauza);
    $lokacije = overpass_venues(44.19917, 17.90194, 4000, 'Zenica', 60);
}

if (!$lokacije) {
    fwrite(STDERR, $lokacije === null
        ? "Nijedan izvor ne odgovara, probaj kasnije\n"
        : "Nije pronađena nijedna lokacija\n");
    exit(1);
}

$q = fn($s) => $s === '' ? 'NULL' : "'" . str_replace("'", "''", $s) . "'";
$redovi = array_map(fn($l) => sprintf("(%s, %s, %s, %s, %.7f, %.7f, %s)",
    $q($l['naziv']), $q($l['opis']), $q($l['adresa']), $q($l['grad']), $l['lat'], $l['lng'],
    $l['osm_id'] ?? 'NULL'
), $lokacije);

echo "USE tusam;\n\n";
echo "INSERT IGNORE INTO venues (naziv, opis, adresa, grad, lat, lng, osm_id) VALUES\n";
echo implode(",\n", $redovi) . ";\n";
fwrite(STDERR, count($redovi) . " lokacija\n");
<?php
// Jednokratno: povuci lokacije u Zenici s OpenStreetMapa i ispiši INSERT naredbe
// Pokretanje: php backend/database/osm_seed.php > backend/database/seed.sql
require __DIR__ . '/../services/overpass.php';

// Centar Zenice (Univerzitet u Zenici), krug od 4 km.
// Server zna biti zauzet, pa pokušavamo više puta sa sve dužom pauzom.
$lokacije = null;
foreach ([0, 5, 15, 30] as $pauza) {
    if ($pauza) {
        fwrite(STDERR, "Serveri zauzeti, čekam {$pauza}s...\n");
        sleep($pauza);
    }
    $lokacije = overpass_venues(44.19917, 17.90194, 4000, 'Zenica', 60);
    if ($lokacije !== null) {
        break;
    }
}

if (!$lokacije) {
    fwrite(STDERR, $lokacije === null
        ? "Nijedan Overpass server ne odgovara, probaj kasnije\n"
        : "Nije pronađena nijedna lokacija\n");
    exit(1);
}

$q = fn($s) => $s === '' ? 'NULL' : "'" . str_replace("'", "''", $s) . "'";
$redovi = array_map(fn($l) => sprintf("(%s, %s, %s, %s, %.7f, %.7f, %d)",
    $q($l['naziv']), $q($l['opis']), $q($l['adresa']), $q($l['grad']), $l['lat'], $l['lng'], $l['osm_id']
), $lokacije);

echo "USE tusam;\n\n";
echo "INSERT INTO venues (naziv, opis, adresa, grad, lat, lng, osm_id) VALUES\n";
echo implode(",\n", $redovi) . ";\n";
fwrite(STDERR, count($redovi) . " lokacija\n");
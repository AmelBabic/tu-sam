# Tu sam

Mobilna aplikacija za upoznavanje ljudi na seminarima i konferencijama. Organizator postavi QR kod u salu, učesnik ga skenira i vidi ko je još tu, kome može „mahnuti" i s kim, ako je interes obostran, nastaviti razgovor u chatu.

Projekat iz predmeta **Razvoj mobilnih aplikacija**.

## Kako radi

1. Organizator kreira event na nekoj lokaciji (hotel, fakultet, kongresna sala) i dobija QR kod.
2. Učesnik u sali skenira QR kod i ulazi u „sobu" eventa. Prisustvo traje 3 sata, a najkasnije do kraja eventa.
3. Učesnik vidi listu prisutnih s imenom, interesima i kratkim opisom.
4. Može nekome **mahnuti**. Ako druga osoba prihvati, ili i ona mahne njemu, povezani su.
5. Povezani korisnici mogu razmjenjivati poruke, i nakon što event završi.

Listu prisutnih vide samo oni koji su fizički skenirali kod, tako da aplikacija ostaje vezana za stvarno mjesto i vrijeme.

## Arhitektura

```
Flutter aplikacija  ──HTTP/JSON──>  PHP REST API  ──PDO──>  MySQL
                                        │
                                        ├──> Geoapify Places API   (glavni izvor lokacija)
                                        └──> OpenStreetMap Overpass (rezerva)
```

- **Backend:** PHP 8 bez frameworka, jedan ulazni fajl (`index.php`) s routerom, logika podijeljena po kontrolerima.
- **Baza:** MySQL / MariaDB.
- **Frontend:** Flutter (u izradi).
- **Lokacije:** pri pretrazi u blizini backend pita Geoapify. Ako on ne odgovori, pita Overpass, a ako ni on ne radi, vraća lokacije koje već ima u bazi. Svaka uspješna pretraga upisuje nove lokacije u bazu, pa rezerva vremenom raste.

## Struktura projekta

```
tu-sam/
├── app/                        Flutter aplikacija
└── backend/
    ├── index.php               router, sve rute na jednom mjestu
    ├── db.php                  PDO konekcija
    ├── helpers.php             JSON odgovori, čitanje tijela zahtjeva, provjera tokena
    ├── config.example.php      primjer konfiguracije (pravi config.php nije u gitu)
    ├── controllers/
    │   ├── auth.php            registracija, prijava, profil
    │   ├── venues.php          lokacije i pretraga u blizini
    │   ├── events.php          CRUD eventa, aktivni eventi u blizini
    │   ├── presence.php        QR ulaz, lista prisutnih
    │   ├── waves.php           mahanje i konekcije
    │   └── messages.php        chat
    ├── services/
    │   ├── geoapify.php        Geoapify Places API
    │   └── overpass.php        OpenStreetMap Overpass API
    └── database/
        ├── schema.sql          struktura baze
        ├── seed.sql            početne lokacije u Zenici
        └── osm_seed.php        skripta koja generiše seed.sql
```

## Pokretanje backenda

Potrebno: PHP 8.1+ s ekstenzijom `pdo_mysql`, MySQL 8.0.16+ ili MariaDB 10.4+.

```bash
# 1. Instalacija (Ubuntu / Linux Mint)
sudo apt install php-cli php-mysql php-mbstring mariadb-server

# 2. Baza i korisnik
sudo mysql < backend/database/schema.sql
sudo mysql -e "CREATE USER 'tusam_app'@'localhost' IDENTIFIED BY 'neka_sifra';
               GRANT ALL PRIVILEGES ON tusam.* TO 'tusam_app'@'localhost';"
sudo mysql < backend/database/seed.sql

# 3. Konfiguracija: upisati šifru baze i Geoapify ključ
cp backend/config.example.php backend/config.php

# 4. Server
PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:8000 backend/index.php
```

Provjera: `curl localhost:8000/health` treba vratiti `{"status":"ok"}`.

Geoapify ključ je besplatan (myprojects.geoapify.com). Bez njega aplikacija radi, samo se lokacije traže preko Overpassa ili iz baze.

Za Android emulator adresa servera je `http://10.0.2.2:8000`, a za pravi telefon IP adresa računara u istoj mreži.

## API

Svi zahtjevi i odgovori su JSON. Zaštićene rute traže zaglavlje:

```
Authorization: Bearer <token>
```

Token se dobija pri registraciji ili prijavi. Svaka nova prijava poništava prethodni token.

Greške uvijek imaju isti oblik, a kod validacije dolaze sve greške odjednom:

```json
{ "error": "Neispravni podaci", "detalji": ["Naziv je obavezan (max 150 znakova)", "Lokacija ne postoji"] }
```

| Kod | Značenje |
|-----|----------|
| 200 / 201 | uspjeh / kreirano |
| 401 | nedostaje ili neispravan token |
| 403 | nema prava (tuđi event, niste prisutni na eventu) |
| 404 | ne postoji |
| 409 | konflikt (već postoji, event još nije počeo, već odgovoreno) |
| 410 | event je završio |
| 422 | neispravni podaci |

Datumi su u formatu `YYYY-MM-DD HH:MM:SS`. Koordinate (`lat`, `lng`) MySQL vraća kao tekst, npr. `"44.2029880"`.

### Pregled ruta

| Metoda | Ruta | Opis |
|--------|------|------|
| GET | `/health` | provjera servera i baze |
| POST | `/register` | registracija |
| POST | `/login` | prijava |
| GET | `/me` | moj profil |
| PUT | `/me` | izmjena profila |
| GET | `/me/events` | eventi na kojima sam trenutno prisutan |
| GET | `/venues/nearby` | lokacije u blizini (iz baze) |
| POST | `/venues/import` | osvježi lokacije iz vanjskih API-ja i vrati one u blizini |
| POST | `/events` | kreiraj event |
| GET | `/events/mine` | moji eventi (s QR tokenom) |
| GET | `/events/active` | eventi koji upravo traju u blizini |
| GET | `/events/{id}` | detalji eventa |
| PUT | `/events/{id}` | izmjena eventa (samo organizator) |
| DELETE | `/events/{id}` | brisanje eventa (samo organizator) |
| POST | `/events/join` | ulaz skeniranjem QR koda |
| POST | `/events/{id}/leave` | napuštanje eventa |
| GET | `/events/{id}/people` | ko je trenutno na eventu |
| POST | `/waves` | mahni nekome |
| GET | `/waves/incoming` | ko je meni mahnuo |
| POST | `/waves/{id}/respond` | prihvati ili odbij |
| GET | `/connections` | moje konekcije (lista chatova) |
| GET | `/connections/{id}/messages` | poruke |
| POST | `/connections/{id}/messages` | pošalji poruku |

Sve rute osim `/health`, `/register` i `/login` traže token.

### Auth i profil

**POST `/register`**

```json
{ "ime": "Amel", "email": "amel@primjer.ba", "lozinka": "najmanje8" }
```

Odgovor `201`:

```json
{ "id": 2, "ime": "Amel", "token": "1e9d4a89b23c99b6f525..." }
```

**POST `/login`** prima `email` i `lozinka`, a vraća isto što i registracija.

**PUT `/me`**

```json
{ "ime": "Amel", "interesi": "Flutter, AI, startupi", "bio": "Student iz Zenice" }
```

### Lokacije

**GET `/venues/nearby?lat=44.2034&lng=17.9078&radius=500`**

`radius` je u metrima (100 do 10000, podrazumijevano 1000). Rezultati su sortirani po udaljenosti.

```json
[
  {
    "id": 5,
    "naziv": "Hotel Dubrovnik",
    "opis": "hotel",
    "adresa": "Školska",
    "grad": "Zenica",
    "lat": "44.2029880",
    "lng": "17.9070801",
    "osm_id": 11643645324,
    "udaljenost_m": 73
  }
]
```

**POST `/venues/import`**

```json
{ "lat": 44.2034, "lng": 17.9078, "radius": 2000 }
```

`radius` je najviše 3000. Odgovor:

```json
{ "izvor": "geoapify", "novih": 3, "venues": [ ... ] }
```

`izvor` je `geoapify`, `overpass` ili `baza`. Vrijednost `baza` znači da vanjski servisi trenutno ne rade i da je vraćeno ono što je već spremljeno.

### Eventi

**POST `/events`**

```json
{
  "naziv": "IT seminar",
  "opis": "Flutter i PHP u praksi",
  "venue_id": 6,
  "prostorija": "Sala 2",
  "pocetak": "2026-12-20 09:00:00",
  "kraj": "2026-12-20 17:00:00"
}
```

Odgovor `201` sadrži event s podacima o lokaciji i `qr_token`. Token vidi samo organizator, preko ovog odgovora i `GET /events/mine`, a od njega se pravi QR kod.

`PUT /events/{id}` prima ista polja kao kreiranje.

**GET `/events/active?lat=44.2034&lng=17.9078&radius=1000`**

Eventi koji upravo traju na lokacijama u blizini, bez QR tokena.

```json
[
  {
    "id": 4,
    "naziv": "IT seminar",
    "prostorija": "Sala 2",
    "pocetak": "2026-12-16 20:00:00",
    "kraj": "2026-12-16 23:00:00",
    "venue_id": 6,
    "venue_naziv": "Hotel Zenica",
    "venue_adresa": "Kamberovića čikma",
    "venue_lat": "44.2038191",
    "venue_lng": "17.9123259",
    "udaljenost_m": 364
  }
]
```

### Prisustvo

**POST `/events/join`**

```json
{ "qr_token": "9b1e25ee0b3a69e52311e2c8bdf4d3d5" }
```

Ulaz je moguć od 30 minuta prije početka do kraja eventa. Ponovno skeniranje osvježava prisustvo.

Umjesto qr_token može se poslati i kratki kod: { "kod": "K7M-3QX" }. Velika i mala slova, razmaci i crtica nisu bitni.

```json
{ "event": { "id": 1, "naziv": "IT seminar", "...": "..." }, "expires_at": "2026-12-16 23:00:00" }
```

Greške: `404` nepoznat kod, `409` event još nije počeo, `410` event je završio.

**GET `/events/{id}/people`**

Dostupno samo prisutnima i organizatoru. Trenutni korisnik nije na listi.

```json
[
  {
    "id": 3,
    "ime": "Haso",
    "interesi": "AI",
    "bio": "Zenica",
    "joined_at": "2026-12-16 21:34:56",
    "wave_status": "received_pending"
  }
]
```

`wave_status` govori aplikaciji koje dugme da prikaže:

| Vrijednost | Značenje | Dugme |
|------------|----------|-------|
| `null` | nema mahanja | Mahni |
| `sent_pending` | ja sam mahnuo, čeka se odgovor | Čeka se… |
| `received_pending` | on je mahnuo meni | Prihvati |
| `connected` | povezani smo | Poruka |
| `sent_rejected` / `received_rejected` | odbijeno | — |

### Mahanje

**POST `/waves`**

```json
{ "to_user": 3, "event_id": 1 }
```

Oboje moraju biti prisutni na eventu. Odgovor `201` s `"status": "pending"`. Ako je druga osoba već mahnula, odmah su povezani i odgovor je `200` s `"status": "accepted"`. Svakoj osobi se može mahnuti samo jednom.

**POST `/waves/{id}/respond`**

```json
{ "accept": true }
```

**GET `/connections`** vraća listu povezanih osoba sa zadnjom porukom, sortiranu po zadnjoj aktivnosti. `wave_id` iz ove liste je ID konekcije za chat.

### Chat

**GET `/connections/{id}/messages?after_id=0`**

Aplikacija ovo poziva svakih nekoliko sekundi i šalje ID zadnje poruke koju već ima, pa dobija samo nove.

```json
[
  { "id": 2, "sender_id": 3, "sadrzaj": "Super je 👍", "nonce": null, "sent_at": "2026-12-16 21:34:57", "moja": 0 }
]
```

`moja` je `1` za poruke trenutnog korisnika (prikaz desno) i `0` za tuđe (prikaz lijevo).

**POST `/connections/{id}/messages`**

```json
{ "sadrzaj": "Ćao! Šta misliš o predavanju?" }
```

Poruka ima od 1 do 2000 znakova. Pisati mogu samo učesnici prihvaćene konekcije.

## Baza podataka

| Tabela | Sadržaj |
|--------|---------|
| `users` | korisnici, lozinke (hash), token, profil |
| `venues` | lokacije s koordinatama i `osm_id` za prepoznavanje duplikata |
| `events` | eventi vezani za lokaciju, s QR tokenom i trajanjem |
| `presence` | ko je na kojem eventu i do kada (ključ: korisnik + event) |
| `waves` | mahanja i konekcije (`pending`, `accepted`, `rejected`) |
| `messages` | poruke unutar prihvaćenih konekcija |

Lokacija koja ima evente ne može se obrisati. Brisanjem eventa brišu se prisustva, a konekcije i poruke ostaju.

## Sigurnost

- Lozinke se čuvaju kao `password_hash` (bcrypt), a nikad kao čist tekst.
- Svi upiti koriste pripremljene izraze (PDO prepared statements).
- QR token je nasumičan i ne može se pogoditi iz ID-a eventa, a vidi ga samo organizator.
- Šifra baze i API ključ su u `config.php`, koji nije u repozitoriju.
- Poruke za neuspješnu prijavu ne otkrivaju da li email postoji.

## Izvori podataka

Podaci o lokacijama: © [OpenStreetMap](https://www.openstreetmap.org/copyright) contributors, preko [Geoapify](https://www.geoapify.com/) i Overpass API-ja.

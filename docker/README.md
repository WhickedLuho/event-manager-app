# Docker-környezet

A Docker-környezetet Claude-dal közösen raktam össze. Szolgáltatások:

| Szolgáltatás | Feladat | Elérés |
|---|---|---|
| nginx | Reverse proxy: `/api` → Laravel, minden más → Vue | http://localhost:8400 (`APP_PORT`) |
| frontend | Vue 3 + Vite dev szerver (HMR) | csak nginx-en át |
| backend | PHP 8.5-FPM, Laravel | csak belső |
| mysql | MySQL 8.4, InnoDB TDE | csak belső |
| redis | Cache, queue, blacklist | csak belső |
| adminer | DB-struktúra nézegetése (csak localhost) | http://localhost:8450 |
| swagger | API-dokumentáció, Swagger UI (csak localhost) | http://localhost:8460 |
| mailpit | Lokális levelezés | http://localhost:8430 (`MAILPIT_PORT`) |

## Első indítás (PowerShell, a repó gyökeréből)

```powershell
Copy-Item .env.example .env
docker compose build
docker compose up -d
docker compose exec backend composer install
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan jwt:secret
docker compose exec backend php artisan config:clear
docker compose exec backend php artisan migrate
```

A `frontend` konténer induláskor maga futtatja az `npm ci`-t, ezért az első indítás egy-két percig tart (`docker compose logs -f frontend`). Utána az app a http://localhost:8400 címen nyílik; a fejlécben lévő „API: ok” jelzés mutatja, hogy a frontend–nginx–backend lánc működik.

Egyetlen `.env` van, a repó gyökerében: a Compose és a Laravel is ezt használja (a konténerbe `/var/www/html/.env`-ként van mountolva). A Laravel DB-adatai a MySQL-értékekre hivatkoznak, így minden csak egyszer szerepel. Az üres `backend/.env` fájlt a Docker hozza létre a mount célpontjaként; ártalmatlan, git-ignorált, ne írj bele. Az első `composer install` hozza létre a `composer.lock` fájlt.

## Ellenőrzés

```powershell
curl.exe http://localhost:8400/api/health
docker compose exec backend php artisan test
docker compose exec frontend npm run test
```

Várt válasz: `{"status":"ok","checks":{"database":"ok","redis":"ok"}}`.

## TDE ellenőrzése

```powershell
"SELECT STATUS_KEY, STATUS_VALUE FROM performance_schema.keyring_component_status WHERE STATUS_KEY='Component_status'; SELECT NAME, ENCRYPTION FROM INFORMATION_SCHEMA.INNODB_TABLESPACES WHERE NAME LIKE '%/%' AND NAME NOT LIKE 'mysql/%' AND NAME NOT LIKE 'sys/%';" | docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -uroot -t'
```

Az SQL a standard bemeneten megy be, így nincs PowerShell-idézőjel-gond, és a jelszó sem kerül a parancssorba.

A `Component_status` értéke `Active`, a táblák `ENCRYPTION` értéke `Y` legyen.

## Mentés és visszaállítás

Szabályom: minden adatbázis-módosítás (migráció, bővítés, adatjavítás) előtt mentést készítek. A mysql konténernek futnia kell (`docker compose up -d`), és a migrációt csak sikeres mentés után indítom; a mentés sikerét a `ls backups` mutatja.

```powershell
# Back up to the backups/ directory with a timestamped filename
docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --single-transaction --routines --databases $MYSQL_DATABASE > /backups/backup-$(date +%Y%m%d-%H%M%S).sql'

# Restore (replace the filename with the desired backup). Does not remove tables created after the backup.
docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -uroot < /backups/backup-20261209-150000.sql'
```

A dump nem titkosított (a TDE csak a futó adatbázis fájljait védi), ezért csak lokálisan, a git-ignorált `backups/` mappában tartom. Titkosított mentés production ajánlás (3. szint).

## Adminer

http://localhost:8450 – szerver: `mysql`, felhasználó és jelszó a `.env`-ből (`MYSQL_USER`/`MYSQL_PASSWORD`, vagy `root`/`MYSQL_ROOT_PASSWORD`). A téma az `ADMINER_DESIGN` értékével váltható, utána `docker compose up -d adminer`.

A TDE a lemezen lévő fájlokat titkosítja; egy bejelentkezett kliens (Adminer, Laravel) a szerveren keresztül olvasható adatot lát – ez így helyes. Csak az MFA secret titkosított mezőszinten is. Az Adminer csak a saját gépről érhető el, és csak fejlesztésre való.

## API-dokumentáció

A specifikáció a `docs/api/openapi.yaml` (OpenAPI 3.1); lépésenként, endpointcsoportonként bővül.

- Swagger UI: http://localhost:8460 (a fájl módosítása után elég a böngészőt frissíteni).
- Postman: Import → `docs/api/openapi.yaml`.

A Swagger UI „Try it out” funkciójával a Bearer tokenes végpontok kipróbálhatók (a loginból kapott `access_token`-t az „Authorize” gombnál kell megadni). A refresh-hívást viszont nem: a Swagger UI más originről nem küldi el a `refresh_token` cookie-t. Az app maga ugyanazon az originen fut, ott ez működik; külön teszteléshez Postman ajánlott.

## Erőforrás-korlátok

Minden szolgáltatásnak van CPU- és memóriakorlátja (`deploy.resources.limits`), összesen kb. 4 CPU és 3,5 GB RAM (mysql 1 GB, frontend 1,5 GB az `npm ci`, a Vite és a tesztek miatt, backend 512 MB, a kisebb szolgáltatások 64–128 MB). A Redis saját memóriakorlátja 100 MB (`noeviction`): ha megtelik, hibát ad, ahelyett hogy a konténer korlátjánál leállna. Korlát nélkül a Docker Desktop minden konténernél a teljes VM-memóriát mutatja, és ezeket összeadja.


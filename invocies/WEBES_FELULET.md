# Webes felület Ubuntu-szerveren

Ez az útmutató azt feltételezi, hogy van egy belső hálózaton elérhető Ubuntu-szerver, rajta működő webkiszolgálóval, amely már képes PHP-fájlokat futtatni. A munkatársak böngészőből használják az oldalt; Pythonra és PyMuPDF-re csak a szerveren van szükség.

A PHP-felület az `index.php`-ból elindítja a meglévő `szamla_anonimizalo.py` scriptet. A webkiszolgálónak internet-hozzáférés kell, mert a Python-script a számlalistában lévő URL-ekről tölti le a PDF-eket.

## Mappaszerkezet

Az `index.php` és a Python-script legyen ugyanabban a mappában:

```text
invocies/
├── index.php
├── szamla_anonimizalo.py
├── .venv/       # Ubuntu-szerveren létrehozandó Python-környezet
├── pdf/         # anonimizált PDF-ek
└── download/    # elkészült ZIP-fájlok
```

Az `index.php` automatikusan létrehozza a `pdf` és `download` mappát, ha még nem léteznek.

## 1. Python ellenőrzése és telepítése

Lépj be SSH-n a szerverre, majd ellenőrizd a Python 3 meglétét és verzióját:

```bash
command -v python3
python3 --version
```

Ubuntu 22.04 vagy újabb ajánlott. A szerveren és a létrehozandó virtuális környezetben is legalább Python 3.10 legyen. Ellenőrizd a verziót; a `python3 --version` kimenetének `3.10`-et vagy újabbat kell mutatnia.

Ha a verzió régebbi, ne folytasd a PyMuPDF telepítésével. Régebbi Ubuntu kiadáson a `python3` csomag frissítése is adhat továbbra is 3.8-as vagy 3.9-es Pythont. Frissítsd az Ubuntut támogatott, legalább 3.10-es Pythont tartalmazó kiadásra, majd ellenőrizd újra a verziót.

Ha a `python3` parancs hiányzik, vagy nincs meg a virtuális környezet létrehozásához szükséges csomag, telepítsd:

```bash
sudo apt update
sudo apt install python3 python3-venv python3-pip
```

Ellenőrizd újra:

```bash
python3 --version
python3 -m venv --help
```

## 2. Elkülönített Python-környezet és PyMuPDF

Az alábbi példában a projekt az `/srv/clouderp-szamla-aninimizalo` könyvtárban van. Ha máshová telepítetted, az útvonalat cseréld a ténylegesre.

```bash
cd /srv/clouderp-szamla-aninimizalo/invocies
python3 -m venv .venv
./.venv/bin/python -m pip install --upgrade pip
./.venv/bin/python -m pip install "PyMuPDF==1.28.2"
```

Ellenőrizd, hogy a megfelelő Python-környezetből importálható-e a PyMuPDF:

```bash
./.venv/bin/python -c "import pymupdf; print(pymupdf.__version__)"
```

A sikeres ellenőrzés `1.28.2` verziószámot ír ki. Ezt a verziót használjuk, mert a helyi futtatás ezen a verzión sikeres volt. A verzió rögzítése az eltérő szövegkinyerési viselkedés elkerülésére szolgál. A függőséget ebbe a `.venv` környezetbe telepítsd; ne a rendszer Pythonjába. Az `index.php` automatikusan az `invocies/.venv/bin/python` futtatót keresi.

## 3. PHP-követelmények ellenőrzése

Az oldalnak két PHP-funkcióra van szüksége:

- `proc_open()` — a Python-script elindításához;
- `ZipArchive` — a PDF-ek ZIP-be tömörítéséhez.

Ellenőrzés a parancssori PHP-val:

```bash
php -r 'var_dump(function_exists("proc_open"), class_exists("ZipArchive"));'
```

Mindkét értéknek `bool(true)`-nak kell lennie. Ha a `ZipArchive` hiányzik, Ubuntu alatt általában a PHP-hoz illeszkedő ZIP-bővítmény telepítése szükséges, például:

```bash
sudo apt install php-zip
```

Ha a `proc_open()` értéke `false`, ellenőrizd a PHP `disable_functions` beállítását. PHP-FPM vagy Apache esetén a webkiszolgáló PHP-konfigurációja eltérhet a parancssori PHP beállításától. A bővítmény vagy konfiguráció módosítása után indítsd újra az érintett PHP/webkiszolgáló szolgáltatást.

## 4. Hozzáférések beállítása

A webkiszolgálót futtató felhasználó Ubuntu alatt gyakran `www-data`, de ezt a szerveren ellenőrizd. Ennek a felhasználónak:

- olvasnia és futtatnia kell az `invocies/.venv/bin/python` fájlt;
- olvasnia kell az `index.php` és `szamla_anonimizalo.py` fájlokat;
- írnia kell az `invocies/pdf` és `invocies/download` mappába;
- írnia kell a PHP által használt ideiglenes könyvtárba.

Példa a két kimeneti mappa létrehozására és a szokásos Ubuntu webkiszolgáló-felhasználóhoz rendelésére:

```bash
sudo install -d -o www-data -g www-data -m 0750 \
  /srv/clouderp-szamla-aninimizalo/invocies/pdf \
  /srv/clouderp-szamla-aninimizalo/invocies/download
```

Ellenőrizd a Python-környezetet kifejezetten a webkiszolgáló felhasználójaként is:

```bash
sudo -u www-data /srv/clouderp-szamla-aninimizalo/invocies/.venv/bin/python \
  -c "import pymupdf; print(pymupdf.__version__)"
```

Ennek is verziószámot kell kiírnia. Ha nem `www-data` futtatja a PHP-t, a parancsban azt a felhasználót használd.

## 5. Webes felület elérése

Az `index.php`-t a meglévő Apache/Nginx és PHP-beállítás szerint tedd elérhetővé. A webkiszolgáló gyökere vagy az adott útvonal az `invocies/` mappára mutasson; az oldalt ezután a szerver belső hálózati címén lehet megnyitni.

## 6. Használat

1. Tallózd be a tabulátorral tagolt számlalistát `.txt` fájlként.
2. Kattints a **Számlák feldolgozása** gombra.
3. Az elkészült anonimizált PDF-ek az `invocies/pdf` mappába kerülnek. A feltöltött lista a feldolgozás után törlődik.
4. A **PDF-ek tömörítése ZIP-be** gomb a `pdf` mappa PDF-jeiből egyedi nevű ZIP-et készít a `download` mappába. A fájlnév formátuma `YYYY-MM-DD-HHMMSS-randomhex.zip`.
5. A ZIP letölthető az oldalról. Az ürítőgombok a `pdf`, illetve `download` mappa tartalmát törlik, a mappákat megtartják.

A Python-script nem írja felül a már létező nevű kimeneti PDF-et. Ha újra szeretnél készíteni egy korábban feldolgozott számlát, előbb ürítsd ki a `pdf` mappát.

## Hibakeresés

### `kilépési kód: 127`

Ez általában azt jelenti, hogy a PHP nem találta a Python-futtatót, vagy nem tudta elindítani. Nem feltétlenül PyMuPDF-hiány: ha a Python elindul, de nincs benne PyMuPDF, a script külön „Hiányzik a PyMuPDF” üzenetet ír.

Ellenőrizd az alábbiakat:

1. Létezik-e a venv futtatója:

   ```bash
   ls -l /srv/clouderp-szamla-aninimizalo/invocies/.venv/bin/python
   ```

2. Lefut-e a PyMuPDF-import a webkiszolgáló felhasználójaként a 4. pont parancsával.
3. A venv az `invocies/.venv` helyen van-e. Az `index.php` ezt az útvonalat automatikusan felismeri.

Ha a venv máshol található, a PHP-folyamat `PYTHON_BINARY` környezeti változójában kell megadni a Python-futtató teljes elérési útját. A PHP-FPM/Apache konfigurációjában beállított környezeti változó a parancssori PHP-tól független lehet.

### „Hiányzik a PyMuPDF”

A Python elindult, de a PHP által futtatott Python-környezetből hiányzik a PyMuPDF. Futtasd újra a 2. pont telepítési parancsait az `invocies/.venv` könyvtárban, majd ellenőrizd az importot.

### `No matching distribution found for PyMuPDF==1.28.2`

Ellenőrizd a virtuális környezet Python-verzióját:

```bash
/srv/clouderp-szamla-aninimizalo/invocies/.venv/bin/python --version
```

Ha 3.10-nél régebbi, a `.venv` túl régi Pythonból készült; frissítsd az Ubuntu/Python-környezetet, majd hozd létre újra a virtuális környezetet. Ha a Python 3.10 vagy újabb, de a csomag továbbra sem található, a szerver pip-csomagindexe vagy tükörszervere lehet elavult; ennek frissítését a szerver üzemeltetőjével kell egyeztetni.

### A ZIP nem készül el

Ellenőrizd, hogy a PHP-környezetben elérhető-e a `ZipArchive`, és a PHP-felhasználó írhat-e a `download` mappába. ZIP csak akkor készül, ha a `pdf` mappában van legalább egy PDF.

### Feltöltési vagy időtúllépési hiba

A PHP `upload_max_filesize` és `post_max_size` értékei korlátozzák a feltöltést. Az oldal kikapcsolja a PHP saját végrehajtási időkorlátját a feldolgozás idejére, de az Apache, Nginx, PHP-FPM vagy proxy időkorlátja ettől még megszakíthatja a kérést. Hosszabb futásnál ezeket a szerverbeállításokat is ellenőrizni kell.

Ha az oldalon megjelenik a **Feldolgozási napló**, abban látható a Python-script kimenete és hibaüzenete.

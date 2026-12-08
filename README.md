# Számlák vevőadatainak kitakarása

## 1. Mire való a program?

A `szamla_anonimizalo.py` egy tabulátorral tagolt TXT-fájl utolsó oszlopában található hivatkozásokról letölti a számlákat. Kizárólag a „VEVŐ” felirat alatti adatmező szövegét törli, és fekete kitakarással jelöli a helyét. A számlaszámot, rendelési adatokat, termékeket, árakat és az eladó adatait megőrzi.

A kitakarás valódi PDF-tartalomtörlés: nem egyszerűen fekete fedőréteget helyez az eredeti szövegre. A kitakaráson kívüli szöveg kereshető és másolható marad. A program új PDF-et ír, majd ellenőrzi a vevőmező törlését és az azon kívüli szöveg, illetve szövegpozíciók megőrzését.

A feldolgozás a saját számítógépen történik. A program a számlák letöltéséhez használ internetet, AI-szolgáltatáshoz nem küldi el őket.

**Hatókör:** a program a kipróbált számlasablonhoz készült. A vevőmezőt a „VEVŐ:”, „Fizetési mód:” és „Megnevezés” feliratok alapján azonosítja. Nem általános személyesadat-felismerő: a vevőmezőn kívül előforduló adatokat nem keresi és nem törli.

Digitálisan aláírt számlát is feldolgoz. A módosított másolat eredeti digitális aláírása nem marad érvényes. Az aláírás látható jelzése ettől még megjelenhet a PDF-ben. Az eredeti számlát a forrásrendszerben változatlanul meg kell őrizni.

## 2. Melyik mappában dolgozunk?

Mindkét rendszeren a saját felhasználó **Downloads** mappáján belül hozz létre egy **invoices** mappát.

| Rendszer | Szokásos elérési út | A parancsokban használt alak |
| --- | --- | --- |
| Windows | `C:\Users\felhasznalonev\Downloads\invoices` | `$HOME\Downloads\invoices` PowerShellben |
| macOS | `/Users/felhasznalonev/Downloads/invoices` | `~/Downloads/invoices` Terminálban |

A `~` a saját felhasználói mappa rövidítése. Windows PowerShellben is használható, de az egyértelműség kedvéért az útmutató `$HOME`-ot ír. A Fájlkezelő vagy Finder magyarul „Letöltések” néven is mutathatja a mappát, miközben a parancssori neve `Downloads`.

**Kivétel:** Windows alatt a Letöltések mappa áthelyezhető például másik meghajtóra vagy céges tárhelyre. Ilyenkor a `$HOME\Downloads` nem feltétlenül a tényleges Letöltések mappa. A Fájlkezelő címsorában ellenőrizd az útvonalat, és a további parancsokban azt használd.

## 3. A két szükséges fájl

Helyezd az `invoices` mappába:

- `szamla_anonimizalo.py` — a legutóbbi Python-scriptet;
- `szamlak.txt` — a számlalinkeket tartalmazó állományt.

Az egységes parancsokhoz nevezd át a TXT-t **szamlak.txt** névre, ékezet nélkül. Ne változtasd meg a tartalmát.

A TXT első oszlopában a számla azonosítója, utolsó oszlopában a teljes PDF URL szerepeljen. Az oszlopokat valódi tabulátor válassza el. Az első sor lehet fejléc. Az üres sorokat és a „nincs számla” jelölésű sorokat a program kihagyja. A fájlt lehetőleg UTF-8 kódolással exportáld; a fejlécen kívüli sorok végére ne kerüljön extra üres oszlop.

Windows Fájlkezelőben kapcsold be a fájlnévkiterjesztések megjelenítését. Ellenőrizd, hogy a script neve ne `szamla_anonimizalo.py.txt`, a TXT-é pedig ne `szamlak.txt.txt` legyen. A scriptet ne szövegszerkesztőből másold ki újra: a letöltött `.py` fájlt használd.

## 4. Windows: első telepítés

### 4.1. Python telepítése

Az útmutató Python **3.13** verzióval használható egységesen. Ha ez már telepítve van, nem szükséges újratelepíteni.

1. Nyisd meg a [Python hivatalos Windows-letöltéseit](https://www.python.org/downloads/windows/).
2. Válassz egy Python 3.13.x kiadást, és azon belül a gépedhez megfelelő telepítőt. A legtöbb Intel/AMD számítógéphez a Windows installer (64-bit) való; ARM gépnél ARM64 telepítő szükséges.
3. Indítsd el a telepítőt. Ha látható az **Add python.exe to PATH** opció, jelöld be. A Python launchert is hagyd települni.
4. Fejezd be a telepítést. Zárd be a korábban megnyitott parancssori ablakokat.

Ha már az új Python Install Manager van telepítve, a `py install 3.13` paranccsal is telepíthető ez a verzió. Ez a parancs a régebbi Python launcherben nem érhető el; ott a fenti telepítőt használd.

### 4.2. PowerShell megnyitása és ellenőrzés

A Start menüben keresd meg a **PowerShell** alkalmazást, és indítsd el. Rendszergazdai mód nem szükséges.

A parancsokat egyenként másold be, és mindegyik után nyomj Entert. A kódblokkok jelöléseit ne másold be.

```powershell
py -3.13 --version
```

Az elvárt eredmény `Python 3.13.x`. Ha a `py` nem található, ellenőrizd a telepítést. Ha a `python --version` már 3.13.x verziót mutat, a következő környezetlétrehozó parancsban `py -3.13` helyett `python` is használható.

### 4.3. Mappa és elkülönített futtatási környezet

```powershell
New-Item -ItemType Directory -Force -Path "$HOME\Downloads\invoices"
```

```powershell
Set-Location "$HOME\Downloads\invoices"
```

Ha még nem tetted meg, másold ide a scriptet és a TXT-t. A tartalmat így ellenőrizheted:

```powershell
Get-ChildItem
```

Hozd létre a helyi Python-környezetet:

```powershell
py -3.13 -m venv .venv
```

A `.venv` mappa a program saját Python-környezetét tárolja. **Nem szükséges aktiválni**, mert az alábbi parancsok közvetlenül ennek a Pythonját indítják. Emiatt a PowerShell végrehajtási házirendjét sem kell módosítani.

### 4.4. Függőség telepítése

```powershell
.\.venv\Scripts\python.exe -m pip install --upgrade pip
```

```powershell
.\.venv\Scripts\python.exe -m pip install "PyMuPDF>=1.24.2,<2"
```

Egyetlen külön telepítendő csomag a **PyMuPDF**. A többi felhasznált modul a Python része. A verziókorlát a scriptben használt API-hoz igazodik.

Ellenőrzés:

```powershell
.\.venv\Scripts\python.exe -m pip show PyMuPDF
```

Ha megjelenik a csomag neve és verziója, a környezet elkészült.

## 5. macOS: első telepítés

### 5.1. Python telepítése

1. Nyisd meg a [Python hivatalos macOS-letöltéseit](https://www.python.org/downloads/macos/).
2. Válassz egy Python **3.13.x** kiadást, és töltsd le a macOS telepítőcsomagot. A universal2 telepítő Intel és Apple Silicon gépekhez is használható.
3. Nyisd meg a letöltött `.pkg` fájlt, és kövesd a telepítési lépéseket.
4. A telepítés végén nyisd meg az **Applications / Alkalmazások → Python 3.13** mappát, és indítsd el az **Install Certificates.command** fájlt. Várd meg a befejezését. Ez a HTTPS-letöltések tanúsítványkezeléséhez szükséges.

A macOS által esetleg biztosított Python helyett az útmutató az így telepített Python 3.13-at használja. Homebrew nem szükséges.

### 5.2. Terminál megnyitása

Nyomd meg a **Command + szóköz** billentyűket, írd be, hogy **Terminal** vagy **Terminál**, majd nyomj Entert.

```bash
python3.13 --version
```

Az elvárt eredmény `Python 3.13.x`.

### 5.3. Mappa és futtatási környezet

```bash
mkdir -p ~/Downloads/invoices
```

```bash
cd ~/Downloads/invoices
```

Másold ide a két szükséges fájlt, majd ellenőrizd a mappa tartalmát:

```bash
ls
```

Hozd létre a helyi környezetet:

```bash
python3.13 -m venv .venv
```

A `.venv` rejtett mappa, ezért a Finder alapnézetében nem feltétlenül látszik. Nem szükséges aktiválni; közvetlenül a benne található Pythont használjuk.

### 5.4. Függőség telepítése

```bash
./.venv/bin/python -m pip install --upgrade pip
```

```bash
./.venv/bin/python -m pip install "PyMuPDF>=1.24.2,<2"
```

Ellenőrzés:

```bash
./.venv/bin/python -m pip show PyMuPDF
```

Ha a macOS engedélyt kér arra, hogy a Terminál hozzáférjen a Letöltések mappához, engedélyezd a hozzáférést.

## 6. Első próba: egy számla

Mindig az `invoices` mappából indítsd a parancsot.

**Windows / PowerShell:**

```powershell
.\.venv\Scripts\python.exe szamla_anonimizalo.py szamlak.txt --limit 1
```

**macOS / Terminál:**

```bash
./.venv/bin/python szamla_anonimizalo.py szamlak.txt --limit 1
```

A `--limit 1` az első feldolgozható számlalinket választja ki. A program létrehozza az `invoices` mappán belül a **pdf** almappát, és oda menti az eredményt, például `FPB-2026-11683_anonimizalt.pdf` néven.

A folyamatjelzésben a TXT első oszlopának számlaazonosítója szerepel:

```text
[FPB-2026-11683] Feldolgozás...
[FPB-2026-11683] Kész: FPB-2026-11683_anonimizalt.pdf
```

Nyisd meg a kimeneti PDF-et. Ellenőrizd, hogy a vevőadatok helyén fekete kitakarás látható, a „VEVŐ:” felirat megmaradt, és a számlaszám, rendelési adatok, tételek, összegek, valamint minden további oldal olvasható. A keresővel se legyen megtalálható az eltávolított név vagy adószám a vevőmezőben. Ha ugyanaz az adat máshol is szerepel a számlán, azt a program szándékosan nem törli.

## 7. Az összes számla feldolgozása

**Windows / PowerShell:**

```powershell
.\.venv\Scripts\python.exe szamla_anonimizalo.py szamlak.txt
```

**macOS / Terminál:**

```bash
./.venv/bin/python szamla_anonimizalo.py szamlak.txt
```

A folyamat végéig hagyd nyitva az ablakot. A program egyenként dolgozza fel a linkeket. Egy számla hibája esetén továbblép a következőre; az összegzésben jelzi a sikeres és hibás/kihagyott feldolgozások számát.

**A már létező kimeneti fájlokat nem írja felül.** Emiatt az első próba számlájára a teljes futtatáskor „A kimeneti fájl már létezik” üzenet jelenik meg. Ez nem törlési hiba: a korábbi eredmény a `pdf` mappában megmarad. Ha újra szeretnéd elkészíteni, a meglévő kimenetet előbb helyezd át egy másik mappába.

Az automatikus ellenőrzés a szövegtartalmat és pozícióit vizsgálja, nem minden grafikai elem teljes képi azonosságát. A végső felhasználás előtt tekintsd át az elkészült PDF-eket.

## 8. Használat egy későbbi alkalommal

A Python és a PyMuPDF telepítését nem kell minden alkalommal megismételni.

1. Másold az új TXT-t az `invoices` mappába, `szamlak.txt` néven. Ha a korábbi listára még szükség van, előbb nevezd át vagy helyezd át.
2. Nyiss PowerShellt vagy Terminált.
3. Lépj be az `invoices` mappába.
4. Futtasd az első számlás próbát, majd a teljes listát.

Windows belépés:

```powershell
Set-Location "$HOME\Downloads\invoices"
```

macOS belépés:

```bash
cd ~/Downloads/invoices
```

Scriptfrissítésnél az új `szamla_anonimizalo.py` fájllal cseréld le a régit. A `.venv` környezet maradhat, hacsak az új verzióhoz külön telepítési utasítás nem tartozik. A régi kimenetek nem készülnek el újra automatikusan.

## 9. Gyakori hibák

| Üzenet / jelenség | Mit jelent, és mi a teendő? |
| --- | --- |
| A `py` vagy `python3.13` parancs nem található | Ellenőrizd a Python 3.13 telepítését, majd nyiss új parancssori ablakot. |
| Nem található a `.venv` Pythonja | Először lépj az `invoices` mappába. Ha ott nincs `.venv`, hozd létre a környezetet a rendszeredhez megadott paranccsal. |
| `can't open file` / a TXT nem található | Ellenőrizd a mappát és a pontos fájlneveket, különösen a rejtett `.txt` kiterjesztést. |
| Hiányzik a PyMuPDF | A függőséget ugyanabba a `.venv` környezetbe telepítsd, amelynek Pythonjával a scriptet indítod. |
| A kimeneti fájl már létezik | A korábbi PDF megmaradt. Csak akkor helyezd át, ha újra szeretnéd készíteni. |
| `HTTPError`, `URLError`, `TimeoutError` | A letöltés nem sikerült. Ellenőrizd az internetet és a link érvényességét. Próbáld megnyitni a számlalinket böngészőben. A böngészőben működő, de bejelentkezést igénylő link nem feltétlenül tölthető le ezzel a scripttel. |
| Tanúsítványhiba macOS alatt | Futtasd a telepített Python 3.13 mappájában az `Install Certificates.command` fájlt. Céges hálózati tanúsítvány esetén kérj informatikai segítséget. |
| A letöltött tartalom nem PDF | A link helyett például bejelentkezési vagy hibaoldal érkezett. Ellenőrizd a forrást. |
| Nem azonosítható a vevőmező, vagy szöveg nyúlik túl a határán | A számla elrendezése nem illeszkedik a felismert sablonhoz. A script az adott számlát nem menti el; a PDF alapján módosítani kell a felismerést. |
| Űrlapmezőt tartalmazó PDF | A legújabb script a digitális aláírás mezőjét engedi. Más típusú űrlapmezőnél továbbra is külön ellenőrzést kér. |
| Beágyazott fájl vagy XML-adat | A PDF további tartalmat tárolhat, amelyet a vevőmező törlése nem tisztítana meg. A jelenlegi program ezt nem dolgozza fel. |
| Kép található a vevőadatok területén / nincs olvasható adat | Képes, szkennelt vagy eltérő szerkezetű számla lehet. Ehhez más feldolgozás szükséges. |
| A kitakaráson kívüli szöveg vagy annak pozíciója megváltozott | Az ellenőrzés eltérést talált. A program nem menti el az adott eredményt; a forrás PDF vizsgálata szükséges. |

Ha segítséget kérsz, a számlaazonosítót és a teljes hibaüzenetet küldd el. A letöltési URL hozzáférési tokent tartalmazhat, ezért azt ne tedd nyilvános hibajegybe.

## 10. Hivatalos háttéranyagok

- [Python telepítése Windowsra](https://docs.python.org/3/using/windows.html)
- [Python telepítése macOS-re és tanúsítványok](https://docs.python.org/3/using/mac.html)
- [Elkülönített Python-környezetek és pip](https://packaging.python.org/en/latest/guides/installing-using-pip-and-virtual-environments/)
- [PyMuPDF telepítése](https://pymupdf.readthedocs.io/en/latest/installation.html)

Az útmutató a script digitális aláírási mezőt engedő, 2026. november 3-án frissített változatához készült.

# AR Galéria – WordPress plugin

Rozšírená realita na štýl Artivive, bez aplikácie. Divák otvorí **jednu adresu** (napr. `tvojweb.sk/ar`), povolí kameru a namieri ju na ktorékoľvek dielo. Stránka ho rozpozná a priamo na ňom prehrá video.

## Inštalácia

1. Stiahni `ars-ar.zip` (z Releases na GitHube alebo z tohto repozitára).
2. WordPress → Pluginy → Pridať nový → Nahrať plugin → vyber ZIP → Aktivovať.
3. V menu pribudne **AR Galéria**.

Web musí bežať na **HTTPS**, inak mobilné prehliadače nepovolia kameru.

## AR štúdio (`tvojweb.sk/ar/studio/`)

Samostatná stránka na správu diel mimo administrácie WordPressu (podobne ako Artivive Bridge). Prihlásiš sa bežným účtom z webu (stačí rola Autor, ten vidí a upravuje len svoje diela; Editor a Administrátor všetky). V štúdiu sú diela ako dlaždice so stavom (naživo / chýba fotka / chýba video / vypnuté), tlačidlo Pridať dielo a pri každom diele fotka, video, editor scény, odstránenie farby, odkaz a značka AprilTag. Uloženie je hneď naživo. Odkaz „AR štúdio“ je aj v hornej lište WordPressu.

## Vrstvy (ako Artivive Bridge)

V AR štúdiu má každé dielo ľubovoľný počet vrstiev (max. 20): videá a obrázky (aj PNG s priehľadnosťou).
- Vpravo zoznam vrstiev: pridať video/obrázok, poradie ▲▼ (hore = vpredu), oko (viditeľnosť), zámok, duplikovať, zmazať.
- Vľavo nastavenia vybranej vrstvy: umiestnenie (X/Y/Z, otočenie, mierka), priehľadnosť (farba + kvapkadlo, tolerancia, mäkkosť), „Prispôsobiť a orezať na dielo“, orez zo strán, zvuk (len jedna vrstva), dokola, plynulé objavenie, začiatok v sekundách.
- Dole časová os s prehrávaním, prepínač 2D / 3D / Náhľad (náhľad rešpektuje začiatky vrstiev).
- Staré diela sa automaticky prevedú na jednu vrstvu. /ar/ prehráva všetky viditeľné vrstvy vo všetkých enginoch.

## Ako pridať dielo

1. **AR Galéria → Pridať dielo**
2. Názov, **fotka diela** (to, čo kamera rozpoznáva) a **video**.
3. Ulož. Hore sa objaví upozornenie **„Aktualizovať teraz“**. Klikni naň, rozpoznávanie sa pripraví priamo v prehliadači (cca 5–15 s na dielo).
4. Hotovo, dielo je naživo na tej istej adrese.

Výmena videa, názvu alebo odkazu nevyžaduje aktualizáciu rozpoznávania. Pridanie diela, zmena fotky alebo vypnutie diela áno.

## Editor scény (2D / 3D)

Pod výberom fotky a videa je **Editor scény**, podobne ako v Artivive:

- **2D** – pohľad spredu. Video posúvaš, otáčaš a meníš mu veľkosť ťahaním úchytov (nástroje Posunúť / Otočiť / Veľkosť, klávesy W / E / R).
- **3D** – voľný pohľad okolo diela. Video môže vystúpiť pred dielo (os Z), nakloniť sa alebo presahovať mimo rám.
- **Náhľad** – bez úchytov, tak ako to uvidí divák.
- Presné hodnoty sa dajú zadať v paneli vpravo (v % šírky diela a v stupňoch). **Prispôsobiť dielu** vráti video na pôvodné miesto, **Späť** (Ctrl+Z) vráti poslednú zmenu.
- **Pomer strán videa**: „podľa diela“ video roztiahne na celé dielo (pôvodné správanie), „podľa videa“ zachová jeho pomer.

## Odstránenie farby z videa

V editore v časti **Odstrániť farbu z videa**:

1. Zapni voľbu a klikni na **Vybrať z videa**, potom ťukni do videa na farbu, ktorá má zmiznúť (napr. zelené pozadie). Farbu môžeš zadať aj ručne.
2. **Tolerancia** – ako veľmi podobné odtiene sa ešte odstránia. **Mäkkosť okraja** – plynulý prechod na hranách. **Potlačenie presvitania** – odfarbí zelený/farebný lem okolo postavy.
3. Voľba **Šachovnica namiesto diela** ukáže, čo je priehľadné.

Najlepšie funguje jednoliate pozadie, ktoré sa farebne líši od zvyšku videa (greenscreen). Biela alebo čierna sa dá tiež, ale odstráni sa aj rovnako svetlé/tmavé miesto v samotnom zábere.

Zmeny v editore sa uložia tlačidlom **Aktualizovať**. Rozpoznávanie netreba znova pripravovať.

## Ladenie sledovania (chvenie, oneskorenie)

- **Kvalita fotky**: po aktualizácii rozpoznávania sa pri každom diele ukáže „fotka: výborná / priemerná / slabá“. Slabá fotka má málo bodov, ktoré sa dajú sledovať, a video sa na nej chveje a „pláva“. Je to najčastejšia príčina.
- **Nastavenia → Sledovanie diela**: Pevné / Vyvážené (odporúčané) / Plynulé / Vlastné.
- **Ladenie priamo pri diele**: otvor `tvojweb.sk/ar/?ladenie=1`. Zobrazia sa dva posuvníky (Pokoj, Reakcia na pohyb), ktoré menia správanie naživo, a počet rozpoznaných snímok za sekundu. Tretí posuvník „Dorovnanie po pohybe“ určuje, ako rýchlo video dobehne dielo po väčšom pohybe. Parameter `?spracovanie=640` (alebo 480, 960) skúša, v akom rozlíšení beží rozpoznávanie (predvolene 800 px na dlhšej strane, zobrazenie ostáva v plnom rozlíšení). Nájdené hodnoty zadaj do Nastavení ako Vlastné. Počas sledovania sa zobrazuje presne tá snímka z kamery, z ktorej sa vypočítala poloha diela (video tak nedobieha obraz); `?sync=0` to na porovnanie vypne.

## Kvalita kamery

Prehliadač dáva stránke surový obraz z kamery, nie spracovaný obraz ako aplikácia Fotoaparát (bez HDR, nočného režimu, doostrovania). Plugin si preto vyžiada HD rozlíšenie, hlavný zadný objektív (nie širokouhlý ani virtuálny, ktorý prepína objektívy) a súvislé ostrenie, kde to prehliadač dovolí. Nastavenia → Kvalita kamery: Základná / HD / Full HD.

## Engine 8th Wall (`?engine=8thwall`)

Adresa `tvojweb.sk/ar/?engine=8thwall` spustí galériu s enginom [8th Wall](https://8thwall.org). Predvolený engine sa od 0.12.0 vyberá v **Nastavenia → Engine** (predvolene 8th Wall); TraceAR je na `?engine=tracear`, MindAR funguje na `?engine=mindar` (potrebuje Aktualizovať rozpoznávanie). Netreba nič kompilovať – cieľ sa pripraví z fotky diela priamo v mobile (výrez 3:4 zo stredu, diela na šírku sa otočia). Ak dovolíš pohybové senzory, engine kombinuje rozpoznanie obrazu so sledovaním pohybu mobilu (SLAM) a video drží stabilnejšie. `&slam=0` to vypne na porovnanie.

Od 0.13.0 je dielo pri zapnutom SLAM **ukotvené v priestore**: obraz z SLAM drží pohyb mobilu, poloha diela sa priemeruje dlhšie (chvenie z rozpoznávania zmizne) a pri krátkej strate diela (časť vyjde zo záberu) video ostane 1,2 s na mieste. Väčšia odchýlka sa dorovná hneď. `&pokoj=4` ukľudní viac (predvolene 2,5 s, od 0.13.1; drobné odchýlky do ~3 % šírky diela sa berú ako šum), `&zamok=0` ukotvenie vypne na porovnanie. Bez povolených pohybových senzorov (iPhone: Povoliť pri štarte) ukotvenie nefunguje a ostáva bežné vyhladzovanie.

Engine je pribalený v `assets/vendor/8thwall/` pod licenciou Niantic Spatial (binárka, bez úprav, s viditeľným uvedením autora a odkazom na licenciu – stránka ho zobrazuje v rohu).

## Engine TraceAR (`?engine=tracear`)

`tvojweb.sk/ar/?engine=tracear` beží s enginom [TraceAR](https://github.com/CagKebabi/TraceAR) (MIT, Rust→WASM, verzia 0.2.1 – pred 1.0). Marker sa skompiluje z fotky diela priamo v mobile. Má vlastné vyhladzovanie a predikciu polohy, takže posuvníky z `?ladenie=1` naň nepôsobia (ukáže sa len počet snímok/s). `&spracovanie=960` skúsi vyššie rozlíšenie spracovania (predvolene 640).

## Engine encantar.js (`?engine=encantar`)

`tvojweb.sk/ar/?engine=encantar` beží s knižnicou [encantar.js](https://github.com/alemart/encantar-js) 0.5.0 (rozpoznávanie na grafickej karte mobilu). Cieľ sa pripraví z fotky diela priamo v mobile. Licencia **GPLv3** (Free Edition): vľavo dole musí ostať vodoznak „Made with encantar.js“ s odkazom na autora a licenciu, nesmie sa skrývať ani prekrývať. Plugin preto pri tomto engine posúva lištu s dielom vyššie. Bez vodoznaku len s platenou Professional Edition. `&spracovanie=md` skúsi vyššie rozlíšenie rozpoznávania (predvolene `sm+`).

## Engine AprilTag 3 (skúšobný, `?engine=apriltag`)

`tvojweb.sk/ar/?engine=apriltag` nerozpoznáva samotné dielo, ale vytlačenú čiernobielu značku (AprilTag tag36h11) nalepenú pod dielom. Značka sa nájde spoľahlivo aj pri slabom svetle a na hladkých plochách, ale musí visieť pri diele.

1. V diele vyplň **Skutočná šírka diela (cm)**, veľkosť značky (čierny štvorec, predvolene 10 cm) a umiestnenie (pod dielom vľavo / v strede / vpravo). Ulož, dielo dostane číslo značky.
2. **Otvoriť značku na tlač** → tlač v mierke 100 %, premeraj čierny štvorec pravítkom.
3. Nalep ju 2 cm pod spodný okraj diela, rovno, podľa zvoleného umiestnenia.

Čím väčšia značka voči dielu, tým presnejšie sedí video na okrajoch diela (malá značka pod veľkým dielom zväčšuje chybu pri pohľade zboku). `&fov=67` je zorný uhol kamery mobilu v stupňoch (ak video pri pohľade zboku „uteká“, skús 60 alebo 75), `&spracovanie=960` rozlíšenie detekcie. Detektor je [apriltag-js-standalone](https://github.com/arenaxr/apriltag-js-standalone) (BSD-3-Clause), značky z [apriltag-js](https://github.com/veggiedefender/apriltag-js) (MIT).

## Okraj videa

Plocha s videom presahuje dielo na každej strane o 0,5 % šírky diela (pri 1 m diele 5 mm) a krajných 0,4 % (4 mm) sa plynulo stráca. Skutočný okraj diela tak pri jemnom chvení nepresvitá ako tmavá linka a hrana nemá zúbky. Doladenie v adrese: `?presah=0.5&prechod=0.4` (v % šírky diela, 0 = vypnuté).

## Nastavenia a QR

**AR Galéria → Nastavenia a QR**: adresa stránky, nadpis, úvodný text, farba, zvuk a QR kód na stiahnutie (SVG na tlač, PNG).

## Štatistiky

**AR Galéria → Štatistiky** za 7 / 30 / 90 dní, rok alebo celé obdobie:

- návštevy stránky, koľko ľudí spustilo kameru, koľko videlo aspoň jedno dielo
- rozpoznania, unikátni diváci, dopozerané videá a čas sledovania pre každé dielo
- graf po dňoch, rozloženie podľa hodín, zariadenia (iOS / Android / počítač)
- export do CSV (otvorí sa v Exceli)

Neukladajú sa IP adresy ani cookies. Návšteva sa počíta podľa náhodného identifikátora, ktorý zanikne zatvorením karty. Návštevy prihláseného administrátora sa defaultne nepočítajú.

## Tipy, aby rozpoznávanie fungovalo

**Fotka diela**
- Odfoť rovno spredu, celé dielo, bez rámu a okolia, bez odleskov.
- Najlepšie fungujú diela s množstvom detailov a kontrastu. Hladké jednofarebné plochy a pravidelne sa opakujúce vzory sa rozpoznávajú horšie.
- Ak je dielo veľké (fasáda, sgrafito), skús ako „fotku diela“ použiť výrazný výrez, na ktorý ľudia reálne namieria.

**Video**
- Rovnaký pomer strán ako fotka diela, inak sa roztiahne.
- MP4 (H.264), 720p, ideálne do 20 MB. Ľudia budú na mobilných dátach.
- Ak hosting nedovolí nahrať väčšie súbory, vlož do diela adresu videa na inom úložisku. To musí posielať hlavičku `Access-Control-Allow-Origin` (napr. Bunny, Cloudflare R2 s CORS), inak sa video na diele nezobrazí.

**Testovanie**
- Vyskúšaj na iPhone (Safari) aj Androide (Chrome), v reálnom svetle pri diele.
- Instagram a Facebook nepovoľujú kameru vo vstavanom prehliadači. Stránka to divákovi vysvetlí.

## Technicky

- MindAR je mierne upravený (označené `ARS:`): rozpoznávanie môže bežať v nižšom rozlíšení ako zobrazenie kamery.
- Rozpoznávanie: [MindAR](https://github.com/hiukim/mind-ar-js) 1.2.5 (MIT), 3D: three.js r150 vrátane OrbitControls a TransformControls (MIT). Všetko je pribalené v pluginu, nič sa nenačítava z cudzích serverov.
- Diela: vlastný typ príspevku `ars_ar_work`. Súbor rozpoznávania: `wp-content/uploads/ars-ar/`. Štatistiky: tabuľka `{prefix}ars_ar_events`.
- Udalosti sa posielajú na `/wp-json/ars-ar/v1/e`.
- Ak používaš cache plugin, vylúč adresu `/ar/` z cache.

## Vydanie novej verzie

1. Zvýš číslo verzie v `ars-ar.php` (hlavička aj `ARS_AR_VERSION`).
2. Na GitHube vytvor Release s tagom napr. `v0.2.0`. GitHub Action sama zabalí priečinok `ars-ar` do `ars-ar.zip` a priloží ho k Releasu.
3. Vo WordPresse nahraj ZIP znova, WordPress ponúkne nahradenie existujúcej verzie. Diela aj štatistiky zostanú.

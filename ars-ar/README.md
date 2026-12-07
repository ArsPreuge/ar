# AR Galéria – WordPress plugin

Rozšírená realita na štýl Artivive, bez aplikácie. Divák otvorí **jednu adresu** (napr. `tvojweb.sk/ar`), povolí kameru a namieri ju na ktorékoľvek dielo. Stránka ho rozpozná a priamo na ňom prehrá video.

## Inštalácia

1. Stiahni `ars-ar.zip` (z Releases na GitHube alebo z tohto repozitára).
2. WordPress → Pluginy → Pridať nový → Nahrať plugin → vyber ZIP → Aktivovať.
3. V menu pribudne **AR Galéria**.

Web musí bežať na **HTTPS**, inak mobilné prehliadače nepovolia kameru.

## Ako pridať dielo

1. **AR Galéria → Pridať dielo**
2. Názov, **fotka diela** (to, čo kamera rozpoznáva) a **video**.
3. Ulož. Hore sa objaví upozornenie **„Aktualizovať teraz“**. Klikni naň, rozpoznávanie sa pripraví priamo v prehliadači (cca 5–15 s na dielo).
4. Hotovo, dielo je naživo na tej istej adrese.

Výmena videa, názvu alebo odkazu nevyžaduje aktualizáciu rozpoznávania. Pridanie diela, zmena fotky alebo vypnutie diela áno.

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

- Rozpoznávanie: [MindAR](https://github.com/hiukim/mind-ar-js) 1.2.5 (MIT), 3D: three.js r150 (MIT). Všetko je pribalené v pluginu, nič sa nenačítava z cudzích serverov.
- Diela: vlastný typ príspevku `ars_ar_work`. Súbor rozpoznávania: `wp-content/uploads/ars-ar/`. Štatistiky: tabuľka `{prefix}ars_ar_events`.
- Udalosti sa posielajú na `/wp-json/ars-ar/v1/e`.
- Ak používaš cache plugin, vylúč adresu `/ar/` z cache.

## Vydanie novej verzie

1. Zvýš číslo verzie v `ars-ar.php` (hlavička aj `ARS_AR_VERSION`).
2. Zabaľ priečinok `ars-ar` do ZIP a pridaj ho do GitHub Release.
3. Vo WordPresse nahraj ZIP znova, WordPress ponúkne nahradenie existujúcej verzie. Diela aj štatistiky zostanú.

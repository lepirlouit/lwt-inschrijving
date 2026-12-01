# CLAUDE.md

Richtlijnen voor Claude Code (claude.ai/code) bij het werken aan deze plugin.

## Wat dit is

`lwt-inschrijving` is een WordPress-plugin in één bestand (plus één JS- en één CSS-bestand) voor de jaarlijkse inschrijving van leden van de wielerclub Leeuwse Wieler Toeristen (LWT). Alle teksten voor de gebruiker zijn in het Nederlands (nl_BE). Geen framework, geen build-stap, geen testsuite.

- `lwt-inschrijving.php` — alles aan serverzijde: instellingen, activatie/schema, validatiefuncties, opzoeken van het gezin, shortcode, AJAX-endpoints, opbouw van de wijzigingen, mails, beheerpagina.
- `assets/inschrijving.js` — formulier in vanilla JS (geen afhankelijkheden): toont de kaarten per persoon, vergelijkt live met de geladen gegevens, valideert in de browser, formatteert het rrn.
- `assets/inschrijving.css` — alle regels onder `.lwti`; overschrijft enkele regels van het thema (labels in hoofdletters, marges van lijsten) met een hogere specificiteit / `!important`.

Alle functies, opties, nonces en AJAX-acties gebruiken het prefix `lwti_`.

## Gegevensmodel

De plugin leest de bestaande tabel `ledenlijst` van de club (**zonder prefix**, één rij per lid). Er is geen migratiesysteem voor die tabel; het live schema is de referentie.

- Sleutel: `rijksregisternummer` (opgeslagen als 11 cijfers). Het is ook de sleutel in andere tabellen van de club, dus een gewijzigd rrn wordt **nooit automatisch weggeschreven** — het wordt enkel aan het secretariaat gemeld.
- Gezinnen: gezinsleden hebben `link_rrn` = rrn van het hoofdlid. Waarden van `soort`: `HL-Fam`, `RL-FAM` (rijdend gezinslid), `NRL-FAM` (niet-rijdend), `IND`. `ploeg = 'niet-fietser'` betekent niet rijdend.
- `gebdatum` is vrije tekst in de databank; normaliseer met `lwti_norm_date()`.
- WordPress-gebruikers zijn aan leden gekoppeld via een kolom `rijksregisternummer` in de gebruikerstabel.

Eigen gegevens van de plugin:
- `{prefix}inschrijvingen` — één rij per inzending (`jaar`, `volgnummer`, `payload` JSON, `samenvatting` JSON, `status`). Aangemaakt met `dbDelta` in `lwti_activate()`.
- `ledenlijst.burgerlijke_staat` — bij activatie toegevoegd als de kolom ontbreekt.
- Schemawijzigingen: verhoog `LWTI_DB_VERSION`; bij `plugins_loaded` wordt `lwti_activate()` opnieuw uitgevoerd als de opgeslagen `lwti_db_version` lager is.

## Gedrag dat behouden moet blijven

- **De server beslist.** `lwti_build_submission()` berekent de wijzigingen opnieuw tegenover de databank, weigert personen die niet tot het gezin van de gebruiker horen en valideert alles opnieuw; vertrouw nooit op de wijzigingen die de JS doorgeeft.
- **De mail aan het secretariaat bevat enkel wijzigingen** (wijziging, rrn, stop, herinschrijving, nieuw), plus waarschuwingen. Ongewijzigde leden staan apart vermeld.
- **Controle van het rrn**: mod 97, `97 - (basis % 97) == controlegetal`, opnieuw geprobeerd met een `2` voor de basis voor geboortes vanaf 2000. Een controlegetal 97 is geldig. De PHP-versie (`lwti_valid_niss`) en de JS-versie moeten gelijk blijven. Een geboortedatum die niet overeenkomt met het rrn geeft een waarschuwing, geen fout.
- **Minderjarigen** (< 18 jaar volgens `gebdatum`) krijgen `burgerlijke_staat = Ongehuwd`, ook afgedwongen aan serverzijde.
- **Volgnummer**: `volgnummer` begint opnieuw bij 1 per `jaar` (lidmaatschapsjaar uit de instellingen), getoond als `JJJJ-NNN`; toegekend onder een MySQL-`GET_LOCK` om dubbele nummers te vermijden.
- Anonieme inzendingen zijn toegelaten (nieuwe leden): honeypot-veld `website`, rate limit per IP, toestemming verplicht. `[lwt_inschrijving admin="1"]` beperkt het formulier tot gebruikers met `manage_options`.

## Werken aan de plugin

- Controleer met `php -l lwt-inschrijving.php` en `node --check assets/inschrijving.js`.
- De assets krijgen als versie de recentste `filemtime` van JS/CSS; bij wijzigingen aan enkel de assets hoeft de versie dus niet omhoog.
- Houd `Version:` in de header van de plugin gelijk aan `LWTI_VERSION`.
- Zet geen e-mailadressen, ledengegevens of wachtwoorden in de code: de ontvangers staan in de optie `lwti_settings` (wp-admin › Inschrijvingen › Instellingen).

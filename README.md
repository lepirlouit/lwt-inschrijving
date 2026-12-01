# LWT Inschrijving

WordPress-plugin voor de jaarlijkse inschrijving van leden van de wielerclub Leeuwse Wieler Toeristen (LWT).

- Vult de gegevens van het lid en zijn gezin (partner, kinderen) vooraf in vanuit de tabel `ledenlijst` van de club.
- Leden kunnen hun gegevens verbeteren, gezinsleden toevoegen of schrappen en zich opnieuw inschrijven.
- Controleert het rijksregisternummer (mod 97), zet het tijdens het typen in het juiste formaat en waarschuwt als het niet overeenkomt met de geboortedatum.
- Velden die de buitenlandse politie vraagt: geboorteplaats en burgerlijke staat (automatisch *Ongehuwd* voor minderjarigen).
- Stuurt het secretariaat een mail met **enkel de wijzigingen** die moeten gebeuren (met kopie (Cc) en een exemplaar voor het lid).
- Elke inzending krijgt een volgnummer dat elk jaar opnieuw bij 1 begint (bv. `2027-001`).
- Beheerpagina *Inschrijvingen*: overzicht van de inzendingen, markeren als verwerkt, instellingen voor jaar, ontvangers en betalingsinformatie.

## Gebruik

Shortcode: `[lwt_inschrijving]`. Met `[lwt_inschrijving admin="1"]` is het formulier enkel zichtbaar voor beheerders (om te testen).

## Vereisten

- WordPress, PHP 7.4+.
- Een tabel `ledenlijst` (zonder prefix) met de kolommen van de club (`rijksregisternummer`, `link_rrn`, `soort`, `ploeg`, …). Bij activatie voegt de plugin de kolom `burgerlijke_staat` toe en maakt hij zijn eigen tabel `{prefix}inschrijvingen` aan.
- De gebruikerstabel van WordPress heeft een kolom `rijksregisternummer` nodig om gebruikers aan leden te koppelen.

Deze plugin is geschreven voor de databank van één club en is geen algemene plugin.

Auteur: Benoît de Biolley — https://le.pirlou.it/

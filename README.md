# CircleOne Polylang-uudelleenkäännös

WordPress-lisäosa, jolla sivun olemassa olevat käännökset käännetään uudelleen yhdellä painalluksella. Kun päivität suomenkielistä sivua, saat muutokset muille kielille Polylangin kielisivupalkista ilman, että käännöksiä tarvitsee avata yksitellen.

Lisäosa käyttää Polylang Pron omaa konekäännöstä (DeepL). Polylang Pro konekääntää vain silloin, kun uusi käännös luodaan. Tämä lisäosa tekee saman olemassa olevalle käännökselle.

![Uudelleenkäännä-osio lohkoeditorin sivupalkissa](assets/screenshot.png)

## Käyttö

1. Lataa `circleone-polylang-retranslate.zip` [uusimmasta julkaisusta](https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/latest) ja asenna se WordPressin lisäosahallinnasta.
2. Aktivoi lisäosa. Asetuksia ei ole.
3. Avaa oletuskielinen sivu tai artikkeli lohkoeditorissa ja tallenna muutoksesi.
4. Avaa Polylangin kielisivupalkki editorin työkalurivin käännöskuvakkeesta. Osio **Uudelleenkäännä** on sivupalkin lopussa Polylangin oman käännösluettelon alla. Osiossa on rivi jokaiselle kielelle, jolla sivulla on jo käännös.
5. Paina kielen kohdalla **Uudelleenkäännä** tai käännä kaikki kielet peräkkäin painikkeella **Käännä kaikki uudelleen**.

Lisäosa kysyy varmistuksen ennen käännöstä, koska käännös korvaa aiemman käännöksen sisällön. Kielen nimen vieressä oleva linkki avaa käännöksen muokattavaksi uuteen välilehteen.

| Vaatimus | Versio |
|---|---|
| WordPress | 7.2 tai uudempi |
| PHP | 8.4 tai uudempi |
| Polylang Pro | 3.8 tai uudempi, konekäännös käytössä ja DeepL-avain asetettu |

Osio näkyy vain, kun kaikki nämä ehdot täyttyvät:

- sivu on sivuston oletuskielellä
- sivulla on vähintään yksi käännös, jota saat muokata
- sisältötyyppi on Polylangissa käännettävä, eikä mikään lisäosa ole rajannut sitä pois
- Polylang Pron konekäännös on päällä ja sen avain toimii.

## Mitä käännetään

Lisäosa kääntää uudelleen sivun otsikon, otteen ja sisällön. Käännös tallennetaan olemassa olevan käännöksen päälle, ja käännöksen tila säilyy: julkaistu sivu pysyy julkaistuna ja luonnos luonnoksena.

**Vain sivu itse käännetään.** Sivuun liitettyä sisältöä ei lähetetä käännettäväksi, eikä sen käännöksiä muuteta. Liitettyä sisältöä ovat sivun kategoriat ja avainsanat, sisällön kuvat (kun Polylang kääntää mediatiedostot), synkronoidut lohkomallit ja navigaatiolohkojen valikot. Niillä on omat käännöksensä, jotka on usein korjattu käsin.

**Käännös tehdään tallennetusta versiosta.** Kun editorissa on tallentamattomia muutoksia, painikkeet ovat poissa käytöstä ja osio pyytää tallentamaan ensin.

**Käännös korvaa käsin tehdyt korjaukset.** Koko sivu käännetään joka kerta alusta. Aiemman käännöksen saa takaisin WordPressin versiohistoriasta, jos sisältötyypillä on versiot käytössä.

## Rajoitukset

- Käännös tehdään vain oletuskielestä muihin kieliin. Käännöstä ei voi kääntää takaisin, joten alkuperäinen sivu ei voi korvautua.
- Uutta käännöstä lisäosa ei luo. Se tehdään Polylangissa kuten ennenkin.
- Osio on vain lohkoeditorissa.
- Polylangin sivupalkissa ei ole paikkaa toisen lisäosan osiolle, joten lisäosa lisää osion sivupalkin loppuun itse sivupalkin tunnisteen perusteella. Jos Polylang muuttaa sivupalkkiaan, osio ei näy ennen lisäosan päivitystä.
- Jos käännös on Polylangissa synkronoitu lähdesivun kanssa, Polylang purkaa synkronoinnin, kun käännös korvataan konekäännöksellä.
- Jokainen käännös kuluttaa DeepL-merkkejä koko sivun verran.
- Lisäosa käyttää Polylang Pron sisäisiä luokkia, jotka eivät ole julkista rajapintaa. Uusi Polylang Pron versio voi siksi vaatia lisäosan päivityksen. Kutsut ovat yhdessä tiedostossa, `includes/class-retranslator.php`.

## Sisältötyypin rajaaminen pois

Lisäosa, joka tekee oman sisältötyyppinsä käännökset itse, voi rajata tyypin pois suodattimella `circleone_polylang_retranslate_supports_post_type`. Osio ei silloin näy tyypin editorissa, ja REST-rajapinta vastaa virheellä `invalid_post_type`. Näin uudelleenkäännös ei ohita toisen lisäosan käännössääntöjä.

```php
add_filter(
	'circleone_polylang_retranslate_supports_post_type',
	static fn( bool $supported, string $post_type ): bool => 'my_type' === $post_type ? false : $supported,
	10,
	2
);
```

[CircleOne DataHub-matkailukohteet](https://github.com/CircleOneFI/circleone-datahub) rajaa näin pois matkailukohteensa versiosta 0.6.1 alkaen.

## REST-rajapinta

Osio käyttää kahta reittiä nimiavaruudessa `circleone-polylang-retranslate/v1`. Molemmat vaativat kirjautuneen käyttäjän, jolla on oikeus muokata lähdesivua.

| Reitti | Parametrit | Palauttaa |
|---|---|---|
| `GET /translations` | `source_post_id` | `translations`: lista sivun käännöksistä, joita käyttäjä saa muokata (`lang`, `name`, `post_id`, `title`, `edit_url`). Lista on tyhjä, jos sivu ei ole oletuskielellä. |
| `POST /translate` | `source_post_id`, `target_language` (kielen tunnus, esimerkiksi `en`) | `success`, `post_id` ja `post_title` käännöksestä |

Virhe palautetaan WordPressin tavalliseen tapaan kenttinä `code`, `message` ja `data.status`.

| Koodi | Tila | Syy |
|---|---|---|
| `rest_forbidden` | 403 | Käyttäjällä ei ole oikeutta muokata lähdesivua tai käännöstä |
| `invalid_post_type` | 400 | Sisältötyyppi ei ole Polylangissa käännettävä, tai toinen lisäosa on rajannut sen pois |
| `not_default_language` | 400 | Lähdesivu ei ole oletuskielellä |
| `invalid_language` | 400 | Kohdekieltä ei ole sivustolla, tai se on oletuskieli |
| `no_translation` | 404 | Sivulla ei ole käännöstä kohdekielellä |
| `translation_failed` | 500 | Konekäännös tai tallennus epäonnistui. Viestissä on Polylangin virheilmoitus. |

## Lokitus

Kun `WP_DEBUG` on päällä, lisäosa kirjaa jokaisen käännöksen alun ja lopun PHP:n virhelokiin:

```
[CircleOne Polylang-uudelleenkäännös] started: user #1, post #42 -> en (post #43)
[CircleOne Polylang-uudelleenkäännös] completed: post #42 -> en (post #43)
```

## Päivitykset

Lisäosa hakee päivitykset tämän repon julkaisuista. Uusi versio näkyy WordPressin Päivitykset-sivulla kuten muutkin lisäosapäivitykset. Tunnuksia tai avaimia ei tarvita.

## Siirtyminen Polylang Re-translate -lisäosasta

Tämä lisäosa jatkaa aiempaa Polylang Re-translate -lisäosaa (versiot 1.x). Asenna uusi lisäosa ja poista vanha. Asetuksia tai tietokantaan tallennettua tietoa ei ole, joten muuta siirrettävää ei ole.

Versiossa 2.0.0 muuttui kolme asiaa, jotka kannattaa tietää:

- Liitettyä sisältöä ei enää käännetä uudelleen sivun mukana. Versiot 1.x käänsivät sen ja korvasivat samalla sen käännökset.
- Lisäosa toimii Polylang Pro 3.9:ssä. Polylang ei enää anna editorille kenttää, josta versioiden 1.x paneeli luki käännökset, joten vanha paneeli ei näy.
- REST-nimiavaruus on `circleone-polylang-retranslate/v1`. Aiempi oli `pll-retranslate/v1`.

## Kehitys

Testit eivät tarvitse WordPressiä eivätkä asennettavia riippuvuuksia:

```bash
php -d error_reporting=E_ALL tests/run.php   # PHP: REST-reitit, liitetyn sisällön rajaus, käännöstiedostot, päivitykset
node tests/panel.test.js                     # editorin osio
bin/build-zip.sh                             # asennettava circleone-polylang-retranslate.zip
```

Käyttöliittymän tekstit kirjoitetaan koodiin englanniksi, ja suomennos on `languages`-kansiossa. Kun lisäät tai muutat tekstiä, päivitä `.pot`-, `.po`- ja `.json`-tiedostot ja käännä `.mo`-tiedosto komennolla `msgfmt -o languages/circleone-polylang-retranslate-fi.mo languages/circleone-polylang-retranslate-fi.po`. Testit huomauttavat, jos jokin tiedosto jää jälkeen.

Julkaisu tehdään työntämällä tagi muotoa `v2.2.0`. Julkaisun työnkulku tarkistaa, että tagi vastaa lisäosan otsakkeen versiota, `VERSION`-vakiota ja `readme.txt`:n kohtaa `Stable tag`, ajaa testit, rakentaa zip-tiedoston ja ottaa julkaisutiedot `readme.txt`:n muutoslokista.

## Lisenssi

GPL-2.0-or-later, katso [LICENSE](LICENSE). Copyright (C) 2026 CircleOne / Teemu Jönkkäri.

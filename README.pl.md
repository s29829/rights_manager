# Rights Manager – dokumentacja

[English](README.md) | **Polski**

Dokumentacja dla wersji wtyczki **1.04** (ResourceSpace 11).
*(od X.YY)* oznacza wersję wtyczki, w której funkcja się pojawiła. Funkcje bez oznaczenia są
dostępne od 1.00. Historia zmian: [CHANGELOG.md](CHANGELOG.md).

Wtyczka zarządza **zgodami na wizerunek i licencjami hurtowo**: dla całej Featured collection
z podkolekcjami, dla wszystkich zasobów, na których rozpoznano daną osobę, albo dla wszystkich osób
w kolekcji. Ta sama osoba może mieć różne zgody w różnych kolekcjach. Przy każdym zasobie pokazuje, czy prawa są kompletne, może ostrzegać lub blokować przy
pobieraniu i udostępnianiu oraz dopisywać prawa do nazw pobieranych plików.

**Gdzie:** System > Plugins > Rights Manager > **Options**. Stronę otwierają tylko administratorzy
(uprawnienie `a`).

> Status pomaga w pracy, ale nie jest poradą prawną. Wektory twarzy służące do identyfikacji osób to
> dane biometryczne (RODO, art. 9): przed użyciem rozpoznawania twarzy ustal podstawę prawną
> z inspektorem ochrony danych.

---

## Wymagania

Rights Manager współpracuje z trzema wtyczkami wchodzącymi w skład ResourceSpace:

| Wtyczka | Do czego |
|---|---|
| Consent Manager (`consentmanager`) | zgody: osoba, dokument, zakres użycia, data końca |
| License Manager (`licensemanager`) | licencje |
| Faces (`faces`) | strony **People** i **Faces** oraz kontrola twarzy; opcjonalna |

Zgody, licencje i ich powiązania z zasobami zostają w tabelach tych wtyczek, więc ich strony
i powiadomienia działają dalej. Gdy Consent Manager lub License Manager jest wyłączony, jego wpisy
liczą się jako brakujące.

## Reguły

Przypisanie to **reguła**, a nie jednorazowa akcja. Działa też na zasoby dodane później.

| Reguła | Co obejmuje |
|---|---|
| Licencja → Featured collection | wszystkie zasoby w kolekcji i poniżej |
| Zgoda dla wszystkich (Consent for everyone) → Featured collection | każdą osobę na tych zasobach, np. uczestników wydarzenia, którzy wszyscy podpisali zgodę |
| Zgoda → osoba | wszystkie zasoby, na których wtyczka Faces ma przypisaną tę osobę |
| Zgoda → osoba w Featured collection *(od 1.04)* | tylko zasoby z tą osobą w kolekcji i poniżej |

- **Collections:** kolekcje są pokazane jako drzewo, na początku zwinięte *(od 1.01; w 1.00 była to pełna
  lista)*. Kliknij nazwę, żeby rozwinąć gałąź, albo użyj **open all** / **close all** (do 1.02 **Expand all** /
  **Collapse all**). Kliknij **Assign** i wybierz istniejący wpis albo podaj nowy (nazwa, data końca,
  zakres użycia, dokument). Przed zapisem widać, ilu zasobów dotyczy zmiana, ile z nich ma już ten wpis
  i ile twarzy obejmie zgoda dla wszystkich.
- **Wyszukiwanie w drzewie** *(od 1.03 jak w drzewie Collection Access Manager)*: po nazwie lub numerze. Widać
  tylko trafienia i foldery nad nimi, także ze zwiniętych gałęzi; kliknij trafienie, żeby zobaczyć, co jest
  poniżej. Esc czyści wyszukiwanie. **Show only** ogranicza drzewo do kolekcji nie w pełni pokrytych
  (*not fully covered*) albo zaznaczonych (*selected*). Nagłówek i nazwy folderów są widoczne przy przewijaniu.
- **Kilka kolekcji naraz** *(od 1.01)*: zaznacz je i kliknij **Assign to selected collections**. Wszystkie
  dostaną tę samą licencję lub zgodę. Zaznaczona kolekcja obejmuje wszystko poniżej, więc niższe wiersze są
  zaznaczone i zablokowane. Zaznaczenie zostaje po zwinięciu gałęzi i przy wyszukiwaniu; okno przed zapisem
  pokazuje listę wybranych kolekcji. Pole w nagłówku zaznacza wszystkie kolekcje albo wszystkie trafienia.
- **Zakładki w oknie** *(od 1.04)*: **Licence**, **Consent for everyone** oraz, gdy działa wtyczka Faces,
  **Consent for selected people**. Do 1.03 dwie pierwsze były opcjami w jednym formularzu.
- **People:** zaznacz osoby i kliknij **Assign consent to selected people** albo kliknij **Assign** w wierszu
  *(od 1.04)*. „New” tworzy po jednej zgodzie na osobę, z jej nazwą oraz tą samą datą i zakresem. Dokument
  można dodać przy jednej zaznaczonej osobie.
- **Rules and history:** **Remove** usuwa tylko powiązania dodane przez regułę. Powiązania ręczne
  zostają. **Restore** przywraca usuniętą regułę. Historia pokazuje, kto co zmienił.
- Powiązanie dodane przez regułę, a skasowane ręcznie, wróci przy następnej kontroli: zamiast tego
  usuń regułę.
- Gdy kolekcja zostanie skasowana albo wtyczka Faces wyłączona, powiązania z reguł zostają, a reguła
  jest oznaczona.

### Jedna osoba, różne zgody *(od 1.04)*

Ta sama osoba może brać udział w kilku sesjach i za każdym razem zgodzić się na coś innego. Przypisz zgodę
osobie **w kolekcji**:

| Skąd | Jak |
|---|---|
| **Collections** | **Assign** > zakładka **Consent for selected people**: zaznacz osoby rozpoznane w kolekcji. Działa też dla kilku zaznaczonych kolekcji |
| **People** oraz listy na stronie **Faces** | kliknij nazwisko, żeby rozwinąć kolekcje tej osoby, potem **Assign here**. Albo **Assign** > **Only in these collections** |
| **Faces**, strona osoby | zaznacz twarze i kliknij **Assign consent for selected faces**: w oknie będą zaznaczone kolekcje tych zdjęć |
| **Faces > Unknown faces** | przy zapisie nazwiska zaznacz **then assign a consent** |

**Liczy się najbliższa zgoda.** Przykład z trzema zgodami Anny:

| Przypisana do | Obejmuje |
|---|---|
| Anna, wszystkie zasoby | każde zdjęcie Anny poza *Sessions* |
| Anna w *Sessions* | *Sessions* i niżej, oprócz *Sessions / Spring* |
| Anna w *Sessions / Spring* | *Sessions / Spring* i niżej |

- Najbliższa zgoda **zastępuje** pozostałe, także gdy wygasła: zdjęcia w *Spring* mają wtedy status *Blocked*,
  nawet jeśli zgoda na wszystkie zasoby jest nadal ważna. Powiązania w Consent Manager zmieniają się tak samo.
- Zasób w dwóch osobnych kolekcjach z różnymi zgodami tej osoby jest objęty, dopóki ważna jest choć jedna z nich.
  Żeby tego uniknąć, nie umieszczaj tego samego zdjęcia w kolekcjach różnych sesji.
- Ważna **zgoda dla wszystkich** nadal obejmuje każdą osobę w swojej kolekcji. **Withdraw** na stronie People
  nadal blokuje osobę wszędzie; żeby zakończyć zgodę tylko dla jednej kolekcji, wycofaj tę zgodę na stronie
  **Consents and licences**.
- Zgoda należy do osoby, a nie do jednego zdjęcia: obejmuje wszystkie zdjęcia tej osoby w kolekcji, także
  późniejsze. Zdjęcia, które wymagają osobnej zgody, umieść w osobnej kolekcji.
- Nowa zgoda dla kolekcji dostaje jej nazwę w opisie, chyba że wpiszesz własny. Lista zgód w oknie pokazuje,
  gdzie każda z nich jest używana.
- Licencje dotyczą zasobów i nadal przypisuje się je do kolekcji, a nie do osób.

## Status

| Status | Znaczenie |
|---|---|
| **Blocked** | licencja lub zgoda wygasła i nie zastępuje jej inna, ważna, albo zgodę wycofano |
| **Incomplete** | brak licencji, nieznana twarz, osoba bez zgody albo niepotwierdzone dopasowanie twarzy |
| **Not checked** | Faces nie przetworzyło zasobu (albo nie znalazło obrazu) |
| **Expiring** | teraz ważne, ale licencja lub zgoda wkrótce się kończy (domyślnie w ciągu 30 dni, zob. Settings) |
| **Not required** | oznaczone ręcznie: zgoda niewymagana; licencja jest ważna |
| **Cleared** | licencja jest ważna, a każda wykryta twarz ma ważną zgodę i potwierdzone dopasowanie |

Gdy pasuje kilka, widoczny jest pierwszy z tabeli. Warto wiedzieć:

- **Sam status niczego nie blokuje.** Jego skutki ustawia się na stronie **Downloads and sharing**
  *(od 1.02; wcześniej wtyczka tylko informowała)*.
- **Samo dopasowanie twarzy nigdy nie daje statusu Cleared.** ResourceSpace nie zapisuje, czy osobę
  przypisał człowiek, czy program. Takie zasoby pozostają *Incomplete* (face match not confirmed), chyba
  że kolekcję obejmuje zgoda dla wszystkich, zasób oznaczono *Not required* albo ktoś potwierdził
  dopasowanie na stronie **Faces** *(od 1.02)*.
- **Brak wykrytej twarzy nie oznacza, że nikogo nie ma na zdjęciu**, np. gdy ktoś stoi tyłem.
- **Licencje wychodzące** (outbound, prawa udzielone innym) się nie liczą. License Manager domyślnie
  zaznacza „outbound” w nowych wpisach – sprawdź istniejące licencje, jeśli zasoby mają *No licence*.
- **Zgody powiązane ręcznie** liczą się, gdy wygasły, chyba że ta sama osoba (ta sama nazwa) ma ważną.
  Nie pokrywają wykrytej twarzy, bo ResourceSpace nie zapisuje, czyja to twarz.
- Zakres użycia (druk, www …) jest pokazywany, ale nie jest sprawdzany.
- Ostatni dzień ważności liczy się jeszcze jako ważny.

**Not required:** na stronie **Resources** zaznacz zasoby, podaj powód (tłum, osoba publiczna …)
i kliknij **No consent required**. Dotyczy to tylko zgód; brak lub wygaśnięcie licencji nadal widać.

**Strona zasobu:** panel **Rights** pokazuje status każdemu zalogowanemu. Twarze, nazwiska i zgody widzą
osoby, które mogą edytować zasób albo mają uprawnienie `a`, `cm` lub `lm`. W udostępnieniach zewnętrznych
panelu nie ma.

## Twarze (Faces) *(od 1.02)*

- **Confirm matches:** wybierz osobę, zaznacz twarze i kliknij **Confirm: this is the person**.
  Potwierdzenie dotyczy twarzy na tym zdjęciu: zostaje, gdy Faces ponownie przetworzy to samo zdjęcie,
  a przestaje działać po podmianie pliku lub zmianie nazwiska przy twarzy.
- **Not this person** oznacza twarz jako nieznaną i usuwa nazwisko z metadanych zasobu, chyba że ma je inna
  twarz na zdjęciu. Wtyczka Faces może później znów podpowiedzieć to samo nazwisko.
- **Unknown faces:** kliknij **Find similar**, żeby zebrać tę samą osobę z innych zdjęć. Twarze powyżej progu
  podobieństwa z ustawień Faces są zaznaczone. Wpisz nazwisko (zaznacz **new person**, jeśli jeszcze go nie ma)
  i zapisz: twarze zostaną razem nazwane i potwierdzone. Potrzebna jest działająca usługa wtyczki Faces.
- **Listy osób** *(od 1.04)* wyglądają jak drzewo na stronie Collections i mają **Assign** w każdym wierszu. Twarze
  osoby i nieznane twarze można ograniczyć do kolekcji, a przy każdej twarzy osoby widać zgodę, która tam obowiązuje.
- Twarze można nazywać i usuwać z nich nazwiska tylko w zasobach, które możesz edytować.
- W 1.02 na tej stronie nie było widać zdjęć twarzy; poprawiono w 1.03. „No preview” oznacza, że brakuje pliku,
  w którym Faces znalazło twarz, albo że nie masz dostępu do zasobu.

### Nazwiska i metadane (Names and metadata) *(od 1.03)*

Otwórz **Faces > Names and metadata** i wybierz osobę albo kliknij nazwisko na stronie **People**.

| Akcja | Skutek |
|---|---|
| **Rename in all resources** | zmienia nazwisko w polu metadanych wtyczki Faces, więc nowe widać we wszystkich zasobach z tą osobą. Twarze, potwierdzenia, zgody i reguły zostają. Nazwy istniejących zgód się nie zmieniają |
| **Write metadata** | wpisuje wartość, np. nick, do innego pola metadanych wszystkich zasobów z tą osobą albo tylko tych z potwierdzonym dopasowaniem |
| **Save name** dla zaznaczonych twarzy | zmienia nazwisko tylko tym twarzom, np. gdy jedna osoba ma dwie nazwy |

- **Add** zachowuje istniejące wartości i nie dopisuje tej samej drugi raz. Pole, które może mieć tylko jedną
  wartość, jest pomijane, gdy jest już wypełnione. **Replace** usuwa stare wartości, także te dotyczące innych
  osób na tych samych zdjęciach.
- Można wypełniać pola tekstowe, pola wyboru, listy rozwijane, przyciski opcji i dynamiczne słowa kluczowe.
  W polach z listą kilka wartości rozdziel przecinkami. Nowe opcje można tu dodać tylko w dynamicznych słowach
  kluczowych.
- Zasoby, których nie możesz edytować, zablokowane oraz typy zasobów bez tego pola są pomijane i liczone.
- Nie zamykaj strony, dopóki nie pokaże *Done*. Po przerwaniu uruchom tę samą akcję ponownie.
- Wartość jest wpisywana jednorazowo. Zasoby, na których osoba zostanie rozpoznana później, same jej nie dostaną.
- Nie ma wspólnego cofania: starą wartość pokazuje dziennik (log) każdego zasobu.

## Wycofanie zgody *(od 1.02)*

Kliknij **Withdraw** i opcjonalnie podaj powód. **Undo withdrawal** przywraca poprzedni stan.

| Gdzie | Skutek |
|---|---|
| **People** | każdy zasób z twarzą tej osoby ma status *Blocked*, także gdy kolekcję obejmuje zgoda dla wszystkich. Kończą się też zgody przypisane tylko do tej osoby |
| **Consents and licences** | kończy się ta zgoda; ostatnim dniem ważności jest dzień poprzedni. Zasoby objęte inną ważną zgodą nie są blokowane |

- Wycofana zgoda pozostaje zakończona, nawet gdy ktoś zmieni jej datę w Consent Manager.
- Osoba pozostaje wycofana do kliknięcia **Undo withdrawal**, także po przypisaniu nowej zgody.
- Zasoby oznaczone *Not required* nie zależą od zgody i pozostają dostępne.
- Udostępnienia zewnętrzne nie są kasowane. Żeby je objąć, ustaw **Block** dla pobierania; raport CSV
  pokazuje, ile udostępnień ma zasób.

## Pobieranie i udostępnianie (Downloads and sharing) *(od 1.02)*

Dla statusów *Blocked*, *Incomplete*, *Not checked* i *Expiring* wybierz **Allow** (zezwól), **Warn** (ostrzeż)
albo **Block** (zablokuj), osobno dla pobierania i udostępniania. Po instalacji i po aktualizacji wszystko
jest dozwolone.

| | Warn | Block |
|---|---|---|
| **Pobieranie** | pytanie przed pobraniem na stronie zasobu; informacja w formularzu kolekcji | odmowa po stronie serwera, także w udostępnieniach zewnętrznych i dla plików z Format Chooser i Transform. Kolekcja pobiera się bez zablokowanych zasobów |
| **Udostępnianie** | komunikat po otwarciu strony udostępniania | bez nowych i zmienianych linków oraz e-maili dla zasobu albo kolekcji, która go zawiera |

- Status jest liczony w chwili pobrania, więc wycofanie zgody działa od razu.
- Można wybrać **grupy użytkowników bez tych ograniczeń**. Nigdy nie dotyczy to gości z udostępnienia
  zewnętrznego.
- Podgląd w przeglądarce pozostaje widoczny. Kontrola działa na stronie pobierania ResourceSpace: nie zatrzyma
  kogoś, kto zna już bezpośredni adres pliku w filestore. `$hide_real_filepath = true;` w `config.php` kieruje
  wszystkie pliki przez tę stronę.
- Archiwum kolekcji przygotowane wcześniej jako zadanie offline nie jest sprawdzane ponownie.

## Nazwy plików (File names) *(od 1.02)*

Dopisuje informacje o prawach do nazw pobieranych plików, pojedynczo lub w kolekcji, na przykład
`RS1234_portrait_until-2027-01-31_Anna-Kowalska_Studio-Nowak.jpg`. Pliki w ResourceSpace zachowują swoje nazwy.
Po instalacji funkcja jest wyłączona.

**Wzór** (Pattern) to tekst ze znacznikami. Część w `[nawiasach kwadratowych]` jest pomijana, gdy jej znacznik
jest pusty, więc pliki bez informacji o prawach mają zwykłą nazwę. Domyślnie:
`%name[_until-%until][_%people][_%licence]`.

| Znacznik | Znaczenie |
|---|---|
| `%name` | nazwa, której użyłby ResourceSpace (według jego ustawienia nazw plików); wymagany |
| `%until` | do kiedy wolno używać: najwcześniejszy koniec licencji i zgód |
| `%licence_until`, `%consent_until` | koniec licencji; koniec zgody, która kończy się pierwsza |
| `%people` | osoby na zdjęciu: nazwiska z Faces i ze zgód powiązanych ręcznie |
| `%licence`, `%licence_id`, `%licence_use` | licencjodawca, numer, zakres użycia |
| `%consent`, `%consent_id`, `%consent_use` | nazwy i numery zgód, zakres wspólny dla wszystkich |
| `%status`, `%resource` | status praw, ID zasobu |

- Strona pokazuje nową nazwę przykładowego zasobu już podczas pisania.
- Inne metadane, np. pole z prawami autorskimi: dodaj `%field<ID>` do formatu nazw plików w samym
  ResourceSpace (System > System configuration, format nazwy pobieranego pliku). Wejdzie w skład `%name`.
- Przy kilku licencjach liczy się ta, która kończy się ostatnia; przy kilku osobach zgoda, która kończy się
  pierwsza.
- Do wyboru są: format daty, pełne nazwiska, same imiona lub inicjały, liczba nazwisk oraz zamiana polskich
  znaków i spacji. Nazwy dłuższe niż 200 bajtów są skracane.
- **Nazwiska to dane osobowe:** przeczyta je każdy, kto dostanie plik. W udostępnieniach zewnętrznych są
  pomijane, chyba że na to zezwolisz, a także dla użytkowników, którzy nie widzą pola z nazwiskami lub twarzy.
- Nazwa pokazuje prawa z chwili pobrania. Późniejsze wycofanie zgody jej nie zmieni.
- Pliki z Transform zachowują nazwę wybraną w tej wtyczce.

## Raporty i podsumowanie *(od 1.02)*

- **CSV** na stronach Resources (z wybranymi filtrami), People oraz Consents and licences. **CSV (;)** ma
  średniki jako separator, dla Excela w polskiej wersji. Raporty zawierają dane osobowe; historia pokazuje,
  kto je utworzył.
- **Summary** (Settings): codziennie, co tydzień lub co 30 dni jedna wiadomość z liczbą zasobów
  zablokowanych, niekompletnych i wygasających, twarzami do sprawdzenia oraz kończącymi się zgodami
  i licencjami. Trafia do wszystkich administratorów systemu albo do wpisanych użytkowników, jako wiadomość
  systemowa lub e-mail. Wymaga crona ResourceSpace.

## Zgody i licencje (Consents and licences)

Jedna lista wszystkich wpisów z wyszukiwarką. Zaznacz wpisy i ustaw im naraz nową datę końca. Dane
kontaktowe i dokumenty są na stronie wpisu (**Edit**).

**Automatyczna archiwizacja:** Consent Manager i License Manager mogą przenosić zasoby do innego stanu
po wygaśnięciu wpisu. Przenoszą **wszystkie** zasoby powiązane z wpisem – przy regułach może to być cała
kolekcja. Rights Manager ostrzega, gdy ta opcja jest włączona.

## Aktualizowanie danych

- Zmiany są wykonywane małymi krokami, gdy strona opcji jest otwarta. Można ją opuścić – pracę dokończy
  cron ResourceSpace (`batch/cron.php`).
- Zasób dodany do Featured collection lub z niej usunięty jest aktualizowany na końcu tego samego żądania.
- Nowe twarze, nowe nazwiska i wygasłe daty wykrywa pełna kontrola raz na dobę (cron albo otwarcie strony
  opcji) lub przycisk **Check all now**.

## Instalacja i pliki na serwerze

### Pobranie i instalacja

Wtyczka jest dystrybuowana jako archiwum `rights_manager-<wersja>.zip` na stronie wydań:
<https://github.com/s29829/rights_manager/releases>. Archiwum zawiera katalog `rights_manager/` z kodem, licencją
i dokumentacją. Poniżej `<RS_ROOT>` to katalog instalacji ResourceSpace (np.
`/var/www/resourcespace`), a `www-data:www-data` to użytkownik i grupa, które uruchamiają PHP – przy Apache w RHEL, Rocky, Alma
czy Fedorze `apache:apache` (zob. „nginx czy Apache” niżej).

**Przez przeglądarkę:** Plugin Manager > Upload a plugin > wybierz plik `.zip` > Upload (przy
aktualizacji: **Overwrite**).

**Z wiersza poleceń (CLI)** – pobranie, rozpakowanie i uprawnienia:

```bash
VER=<wersja>                     # numer wersji ze strony wydań, np. 1.00
cd /tmp
curl -fLO https://github.com/s29829/rights_manager/releases/download/v$VER/rights_manager-$VER.zip
sudo rm -rf <RS_ROOT>/plugins/rights_manager        # tylko przy aktualizacji (dane wtyczki są w bazie)
sudo unzip -q rights_manager-$VER.zip -d <RS_ROOT>/plugins/
sudo chown -R www-data:www-data <RS_ROOT>/plugins/rights_manager
sudo find <RS_ROOT>/plugins/rights_manager -type d -exec chmod 755 {} \;
sudo find <RS_ROOT>/plugins/rights_manager -type f -exec chmod 644 {} \;
```

**Przez git:** repozytorium <https://github.com/s29829/rights_manager> zawiera pełny katalog wtyczki:

```bash
sudo git clone https://github.com/s29829/rights_manager <RS_ROOT>/plugins/rights_manager
sudo chown -R www-data:www-data <RS_ROOT>/plugins/rights_manager
```

Aktualizacja: `sudo git -C <RS_ROOT>/plugins/rights_manager pull`.

### nginx czy Apache

Wtyczka działa tak samo z oboma serwerami WWW. Różnią się tylko użytkownik uruchamiający PHP, nazwy
usług i kilka ustawień serwera – w poleceniach wyżej użyj użytkownika i grupy z tabeli:

| | nginx + PHP-FPM (Ubuntu / Debian) | Apache (Ubuntu / Debian) | Apache (RHEL, Rocky, Alma, Fedora) |
|---|---|---|---|
| Użytkownik:grupa uruchamiające PHP | `www-data:www-data` | `www-data:www-data` | `apache:apache` |
| Przeładowanie po aktualizacji | `sudo systemctl restart php8.3-fpm` | mod_php: `sudo systemctl reload apache2`; PHP-FPM: `sudo systemctl restart php8.3-fpm` | mod_php: `sudo systemctl reload httpd`; PHP-FPM: `sudo systemctl restart php-fpm` |

- **Kto uruchamia PHP:** przy Apache z mod_php – użytkownik Apache; przy PHP-FPM (nginx lub Apache) –
  użytkownik puli PHP-FPM (`user =` / `group =` w `/etc/php/<wersja>/fpm/pool.d/www.conf`, w rodzinie RHEL
  `/etc/php-fpm.d/www.conf`). Sprawdzenie: `ps -o user= -C php-fpm8.3,php-fpm,apache2,httpd | sort -u`.
- **Uprawnienia:** katalogi `755`, pliki `644`, właściciel = ten użytkownik i grupa (polecenia wyżej).
  Pliki wtyczki muszą być tylko czytelne; `<filestore>` musi być zapisywalny dla tego użytkownika – tak
  samo, jak wymaga tego ResourceSpace.
- **SELinux (rodzina RHEL):** po rozpakowaniu przywróć etykiety plików:
  `sudo restorecon -R <RS_ROOT>/plugins/rights_manager`. Filestore potrzebuje etykiety do zapisu (zwykle ustawionej
  przy instalacji ResourceSpace): `sudo semanage fcontext -a -t httpd_sys_rw_content_t "<filestore>(/.*)?"`
  i `sudo restorecon -R <filestore>`.

Na koniec: System > Plugins, aktywuj „Consent Manager”, „License Manager” i „Rights Manager”, a potem kliknij
**Options** przy Rights Manager. Pierwsza kontrola wszystkich zasobów zacznie się sama.

### Pliki i dane

Reguły, oznaczenia, statusy i historia są w tabelach bazy `rights_manager_rule`, `rights_manager_link`,
`rights_manager_status`, `rights_manager_exempt`, `rights_manager_confirm`, `rights_manager_withdrawal`
i `rights_manager_log`, a ustawienia w `sysvars`. Wtyczka sama tworzy brakujące tabele przy otwarciu strony
opcji lub uruchomieniu crona. **Po aktualizacji otwórz raz stronę opcji:** do tego czasu panel, ograniczenia
i nazwy plików nie działają; użytkownik bazy musi mieć prawo tworzenia tabel,
którego ResourceSpace i tak wymaga. W filestore są tylko dokumenty zgód i licencji, w katalogach ich
własnych wtyczek. Uwzględnij bazę w kopiach zapasowych.

## Reset wtyczki (Reset plugin)

Pole **Reset plugin** w Settings (po wpisaniu `RESET`) usuwa reguły, oznaczenia, potwierdzone dopasowania,
wycofania, statusy, historię i ustawienia. **Zgody, licencje i ich powiązania z zasobami zostają**; powiązania dodane przez reguły można
potem usunąć tylko ręcznie. Żeby je zdjąć, usuń reguły przed resetem. Operacji nie można cofnąć.

## Licencja

- Wtyczka jest udostępniona na licencji **PolyForm Noncommercial License 1.0.0** (plik
  [LICENSE](LICENSE)).
- **Bezpłatnie** można jej używać prywatnie i w celach niekomercyjnych, a także w organizacjach
  niekomercyjnych (edukacja, instytucje publiczne, organizacje charytatywne). Można ją zmieniać
  i udostępniać w tych celach, z zachowaniem tekstu licencji.
- **Użycie komercyjne** (firma, usługi dla klientów, płatny produkt) wymaga pisemnej zgody
  autora: <https://github.com/s29829>. Szczegóły: [LICENSE-COMMERCIAL.md](LICENSE-COMMERCIAL.md).

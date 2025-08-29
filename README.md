kmdynamichtmltoken

KM Dynamic HTML Token pozwala wstawiać do dowolnej treści HTML (np. strona główna, CMS, „Page Configuration Text”, bloki) tokeny w formie [[TOKEN]], które w locie są zamieniane na aktualną, sformatowaną cenę wskazanego produktu lub jego kombinacji.
Ceny wylicza PrestaShop (waluta, VAT, konkretne ceny, reguły, grupy klientów), więc wynik zawsze jest zgodny z konfiguracją sklepu.

Ważne: używaj podwójnych nawiasów kwadratowych – dokładnie jak w przykładach: [[PRICE_EXPRESS]], [[CENA_STANDARD]].

Funkcje

Zamiana [[TOKEN]] → cena produktu/kombinacji w całym HTML (hurtowo, każda wystąpienie).

Obsługa VAT, walut, reguł, konkretnych cen – moduł korzysta z Product::getPriceStatic.

Działa na stronie głównej, stronach CMS oraz – opcjonalnie – na wszystkich stronach.

Tryb DEBUG: owija wstawioną cenę w <span class="kmdht-debug" ...> i dodaje komentarze diagnostyczne w HTML.

Trwała konfiguracja w bazie: mapowania tokenów trzymane są w tabeli PREFIX_kmdht_map (+ lustrzana kopia w Configuration dla zgodności wstecz).

Automatyczna migracja: jeśli wcześniej używałeś JSON w Configuration, moduł przeniesie dane do nowej tabeli.

Kompatybilność PS 1.7 → 8/9 (w PS 8/9 używany jest hook filterOutput + currentLocale->formatPrice).

Wymagania

PrestaShop: 1.7.x – 9.x

PHP: 7.4 – 8.x

Uprawnienia DB do CREATE TABLE (jednorazowo przy instalacji/migracji).

Instalacja

Skopiuj katalog modułu do: modules/kmdynamichtmltoken/.

W BO: Moduły → Menedżer modułów → znajdź KM Dynamic HTML Token → Zainstaluj.

(Opcjonalnie) Podmień ikonę modułu: wgraj własne logo.png do katalogu modułu.

Podczas instalacji zostanie utworzona tabela PREFIX_kmdht_map.
Jeżeli aktualizujesz moduł „przez podmianę plików”, pierwsze wejście w Konfiguruj także sprawdzi i ewentualnie utworzy/zmigruje strukturę.

Konfiguracja

Ścieżka: Moduły → KM Dynamic HTML Token → Konfiguruj

Podmieniaj tokeny na wszystkich stronach – włącz, jeśli chcesz działać poza index/cms.

Tryb DEBUG – włącza obwódki .kmdht-debug i komentarze <!-- KMDHT DEBUG ... --> w HTML.

Mapowanie tokenów – dodaj wiersze: token → ID produktu → (opcjonalnie) ID kombinacji.

Przykładowe mapowania:

Token	ID produktu	ID kombinacji
[[PRICE_EXPRESS]]	4	—
[[PRICE_STANDARD]]	5	—
[[PRICE_PROF40]]	6	40
[[PRICE_PROF41]]	6	41

Kliknij Zapisz.

Użycie w treści (np. Page Configuration Text)

Zamień „twarde” liczby na tokeny:

<td><strong>[[PRICE_EXPRESS]]</strong></td>
<td><strong>[[PRICE_STANDARD]]</strong></td>
<td><strong>[[PRICE_PROF40]]</strong></td>


Po odświeżeniu strony tokeny będą zastąpione bieżącymi cenami (np. 11,00 zł).
Możesz używać tokenów także w atrybutach, np. title="Cena: [[PRICE_EXPRESS]]".

Podmiana następuje po stronie serwera. JS, który zmienia treść po załadowaniu strony, nie zostanie automatycznie ponownie przetworzony.

Jak to działa (skrót techniczny)

Hooki:

PS 8/9: filterOutput – modyfikacja odpowiedzi HTTP.

Legacy: actionOutputHTMLBefore / actionOutputHTMLAfter.

header / displayHeader: rejestracja Smarty output filter.

Wyliczanie i formatowanie:

Product::getPriceStatic() (z VAT, regułami, kontekstem klienta).

Formatowanie: currentLocale->formatPrice() (PS 8/9) lub Tools::displayPrice() (PS 1.7); dodatkowo awaryjny fallback.

Tryb DEBUG:

Opakowanie ceny:

<span class="kmdht-debug" data-token="[[...]]" data-id_product="X" data-id_attr="Y">99,00 zł</span>


Komentarz w HTML (zwykle przed </body>/</html>):

<!-- KMDHT DEBUG: hook=filterOutput; ctrl=index; map=3; uri=https://...; ts=2025-... -->


Logi: Parametry zaawansowane → Dziennik (wpisy [kmdynamichtmltoken] ...).

Trwałość danych (DB)

Mapowania są zapisywane w tabeli PREFIX_kmdht_map:

id_kmdht_map (PK), token (unikalny w parze z produktem/atrybutem),
id_product (INT), id_product_attribute (INT, NULL jeśli brak),
date_add, date_upd.

Moduł trzyma też lustrzaną kopię JSON w Configuration (KMDHT_MAP_JSON) – dla kompatybilności wstecz.

Migracja z poprzednich wersji:

Przy instalacji/otwarciu konfiguracji/zapisie: jeżeli brak tabeli – zostanie utworzona.

Jeżeli w tabeli pusto, a w Configuration jest stary JSON – zostanie przepisany do tabeli.

Deinstalacja: domyślnie nie usuwa tabeli (aby nie tracić konfiguracji).
Jeżeli chcesz ją usuwać – w module jest przygotowana metoda dropDb() (do odkomentowania w uninstall()).

Ręczne sprawdzenie (SQL):

SHOW TABLES LIKE 'ps_kmdht_map';
SELECT * FROM ps_kmdht_map ORDER BY id_kmdht_map;

Wskazówki i ograniczenia

Cache (SmartCache, FPC, CDN): po zmianach konfiguracji/treści z tokenami wyczyść cache.

Edytory WYSIWYG: potrafią „upiększać” znaki – upewnij się, że token to dokładnie [[NAZWA]] (bez spacji).

Kolejność hooków: gdy inne moduły zmieniają ten sam HTML, kolejność może mieć wpływ na efekt końcowy.

JS po załadowaniu: jeśli inny skrypt podmienia treść po renderze, nie zobaczysz zamiany tokenu.
Rozwiązania:

wstawiaj token w treść przed działaniem JS,

lub wykonaj podmianę po stronie klienta (własny JS + np. endpoint AJAX do ceny).

FAQ

1) Nie widzę podmiany.
– Włącz DEBUG i sprawdź komentarze KMDHT DEBUG w źródle.
– Zajrzyj do Dziennika – czy są komunikaty „replaced via …” lub błędy Price resolve failed ….
– Upewnij się, że token w treści = token w konfiguracji (wielkość liter, brak spacji).
– Sprawdź, czy strona jest objęta działaniem (włącz opcję „na wszystkich stronach” lub potwierdź, że to index/cms).

2) Skąd wziąć ID kombinacji?
– Z karty produktu → Kombinacje (BO), z adresu/inspektora w BO lub z bazy.

3) Czy tokeny mogą się powtarzać?
– Tak. Wszystkie wystąpienia zostaną podmienione.

4) Multi-shop?
– Obecna wersja zapisuje mapowania globalnie.
Jeśli potrzebujesz per-shop/per-lang – da się rozszerzyć tabelę o id_shop/id_lang i filtrowanie (roadmapa).

Diagnostyka błędów

Price resolve failed: … – problem z pozyskaniem/formatowaniem ceny w Twojej wersji PS; moduł ma fallback, ale jeśli błąd się powtarza, zobacz logi.

no tokens found on page – w HTML nie znaleziono żadnego z mapowanych tokenów (edytor mógł zmienić znaki, albo token został wstawiony przez JS już w przeglądarce).

Struktura plików (skrót)
modules/kmdynamichtmltoken/
├─ kmdynamichtmltoken.php        # logika modułu (hooki, DB, migracja, BO)
├─ logo.png                      # ikona w BO
├─ config.xml                    # metadane modułu
└─ views/
   └─ templates/
      └─ admin/
         └─ configure.tpl        # formularz konfiguracji (mapowania, debug, opcje)

Licencja

Własność autora modułu (KM). Użytek w instalacji sklepu zgodnie z warunkami dystrybucji modułu.

Zmiany (changelog – skrót)

1.6.0 – nowość: trwałe mapowania w DB (PREFIX_kmdht_map) + automatyczna migracja ze starego JSON; zapis w transakcji, logi; zachowany mirroring do Configuration dla zgodności.

1.5.x – PS 8/9 (filterOutput, currentLocale->formatPrice), tryb DEBUG, znaczniki HTML, poprawki stabilności.

1.2.x i starsze – pierwsze wersje z mapowaniem tokenów i podmianą cen.

Kontakt / wsparcie

Przy zgłoszeniu podaj: treść HTML z tokenem, mapowanie (ID produktu/kombinacji), wersję PS/PHP, oraz logi modułu z BO (Parametry zaawansowane → Dziennik).
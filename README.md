#kmdynamichtmltoken

Moduł KM Dynamic HTML Token pozwala wstawiać do dowolnej treści HTML (np. na stronie głównej, w CMS, w „Page Configuration Text”) tokenujące znaczniki typu [[TOKEN]], które w locie zamieniane są na bieżącą, sformatowaną cenę konkretnego produktu lub kombinacji.
Ceny są liczone przez PrestaShop (waluta, VAT, zniżki, reguły koszyka/konkretne ceny, grupy klientów), więc zawsze są aktualne.

Uwaga: używaj podwójnych nawiasów kwadratowych [[...]] – dokładnie tak, jak w przykładach poniżej.

Funkcje

Zamiana tokenów [[TOKEN]] na ceny produktów/kombinacji w całym HTML.

Obsługa cen z podatkiem, walutą i regułami cenowymi (korzysta z Product::getPriceStatic).

Działa na stronie głównej, stronach CMS i – opcjonalnie – na wszystkich stronach.

Tryb DEBUG: owija wstawioną cenę <span class="kmdht-debug" ...> i dokleja znaczniki diagnostyczne w źródle HTML.

Kompatybilność PS 1.7 – 8/9 (w PS 8/9 używany jest filterOutput + currentLocale->formatPrice).

Wymagania

PrestaShop 1.7.x – 9.x

PHP 7.4 – 8.x

Instalacja

Wgraj katalog modułu do modules/kmdynamichtmltoken/.

W panelu administracyjnym wejdź w Moduły → Menedżer modułów, znajdź KM Dynamic HTML Token i kliknij Zainstaluj.

(Opcjonalnie) podmień ikonę modułu, wrzucając swój logo.png do katalogu modułu.

Konfiguracja

Ścieżka: Moduły → KM Dynamic HTML Token → Konfiguruj

(Opcja) Zaznacz „Podmieniaj tokeny na wszystkich stronach”, jeśli chcesz, by działało poza stroną główną i CMS.

(Opcja) Włącz TRYB DEBUG, aby na froncie łatwiej śledzić podmiany (obwódki i komentarze HTML).

W sekcji „Mapowanie tokenów na produkty” dodaj wiersze z tokenami i wskazaniami produktów/kombinacji.

Przykładowe mapowania:

Token	ID produktu	ID kombinacji
[[PRICE_EXPRESS]]	4	—
[[PRICE_STANDARD]]	5	—
[[PRICE_PROF40]]	6	40
[[PRICE_PROF41]]	6	41

Zapisz zmiany.

Użycie w treści (np. Page Configuration Text)

Zamień „twarde” ceny na tokeny:

<td><strong>[[PRICE_EXPRESS]]</strong></td>
<td><strong>[[PRICE_STANDARD]]</strong></td>
<td><strong>[[PRICE_PROF40]]</strong></td>


Po odświeżeniu strony tokeny zostaną zastąpione aktualnymi cenami, np. 11,00 zł.

Działa wszędzie w HTML: w tekście, znacznikach, a nawet w atrybutach (np. title="Cena: [[PRICE_EXPRESS]]"). Pamiętaj tylko, że podmiana następuje podczas renderu serwera – JS, który modyfikuje treść po załadowaniu strony, nie jest automatycznie „rehookowany”.

Jak to działa (w skrócie technicznym)

Moduł rejestruje się w hookach:

PS 8/9: filterOutput – modyfikacja odpowiedzi HTTP,

Legacy: actionOutputHTMLBefore / actionOutputHTMLAfter,

Smarty: rejestruje output filter w header / displayHeader.

Dla każdego zmapowanego tokena sprawdzamy obecność w wygenerowanym HTML i – jeśli jest – pobieramy cenę:

Product::getPriceStatic() z podatkiem, kontekstem klienta, regułami itd.

Formatowanie: currentLocale->formatPrice() (PS8/9) lub Tools::displayPrice() (PS 1.7) – z awaryjnym fallbackiem.

W trybie DEBUG owija cenę w:
<span class="kmdht-debug" data-token="[[...]]" data-id_product="X" data-id_attr="Y">99,00 zł</span>
i wstrzykuje komentarze HTML typu:
<!-- KMDHT DEBUG: hook=..., ctrl=index; map=3; uri=... -->

Tryb DEBUG

Włącz w konfiguracji modułu (checkbox).
Na froncie zobaczysz:

Ceny owinięte w .kmdht-debug (łatwo kliknąć „Zbadaj element” i podejrzeć atrybuty data-...).

Komentarze w źródle strony (tuż przed </body> / </html>), np.:
<!-- KMDHT DEBUG: hook=filterOutput; ctrl=index; map=3; uri=https://...; ts=2025-08-25T... -->

W Dzienniku (Parametry zaawansowane → Dziennik) pojawiają się wpisy modułu [kmdynamichtmltoken] ... z informacjami o wejściu w hook i ewentualnych błędach pozyskania ceny.

Wskazówki i ograniczenia

Cache: jeśli używasz cache (SmartCache, full-page cache, CDN), wyczyść go po zmianach konfiguracji albo treści z tokenami.

WYSIWYG/edytor: niektóre edytory mogą przepisywać znaki. Upewnij się, że token ma dokładnie formę [[NAZWA]] (bez spacji).

Kolejność hooków: moduł stara się podmieniać treść na różnych etapach. Gdy inne moduły modyfikują ten sam HTML, kolejność może mieć znaczenie.

JS po załadowaniu: jeśli inny skrypt wymienia zawartość już po renderze serwerowym, nie zobaczysz podmiany tokenu. Wtedy:

wstawiaj token w źródłowej treści (przed działaniem JS),

lub zrób własną, prostą podmianę po stronie klienta (JS), pobierając cenę via AJAX (to poza zakresem tego modułu).

FAQ

1) Nie widzę podmiany.
– Włącz DEBUG, sprawdź w źródle strony komentarze KMDHT.
– Zobacz Dziennik – czy są wpisy „replaced via …” lub błędy „Price resolve failed …”.
– Upewnij się, że token w treści i token w konfiguracji są identyczne (wielkość liter, brak spacji).
– Sprawdź, czy strona jest objęta (włącz „na wszystkich stronach” lub potwierdź, że to index/cms).

2) Skąd wziąć ID kombinacji?
– Z karty produktu → kombinacje (w BO) lub z adresu/inspektora w BO/DB. Wpisz ID w kolumnie „ID kombinacji”.

3) Czy mogę używać tokenów w atrybutach HTML?
– Tak, np. title="Cena: [[PRICE_STANDARD]]".

4) Czy tokeny mogą się powtarzać?
– Tak. Jeden token może wystąpić wiele razy, zostanie podmieniony hurtowo.

Multi-shop i kontekst

Moduł korzysta ze standardowego Configuration. Ustawienia są zapisywane dla bieżącego kontekstu sklepu (zgodnie z konfiguracją PS). Jeśli pracujesz w trybie multi-shop, przełącz się na właściwy sklep, zanim zapiszesz mapowania.

Przykładowy fragment treści (strona główna)
<tr>
  <td class="text-start">Cena programu</td>
  <td><strong>[[PRICE_EXPRESS]]</strong></td>
  <td><strong>[[PRICE_STANDARD]]</strong></td>
  <td><strong>[[PRICE_PROF40]]</strong></td>
</tr>

Diagnostyka błędów

„Price resolve failed: …” – zwykle brak metody formatowania w Twojej wersji PS/konflikt; moduł ma fallback, ale zajrzyj do dziennika, jeśli błąd się powtarza.

„no tokens found on page” – moduł nie znalazł żadnego z mapowanych tokenów w wygenerowanym HTML (być może edytor przepisał znaki albo token został wstawiony przez JS już po stronie przeglądarki).

Struktura plików (skrót)
modules/kmdynamichtmltoken/
├─ kmdynamichtmltoken.php        // logika modułu
├─ logo.png                      // ikona w BO
├─ config.xml                    // metadane modułu
└─ views/
   └─ templates/
      └─ admin/
         └─ configure.tpl        // formularz konfiguracji

Licencja

Własność autora modułu (KM). Użytek w instalacji sklepu zgodnie z warunkami dystrybucji modułu.

Zmiany (changelog skrót)

1.5.0 – obsługa PS 8/9 (filterOutput, currentLocale->formatPrice), tryb DEBUG, markery HTML, lepsze logowanie, poprawki kompatybilności i bezpieczeństwa.

1.2.x i starsze – pierwsze wersje z mapowaniem tokenów i podmianą cen.

Kontakt / wsparcie

Zgłoszenia błędów i pytania: przez panel PrestaShop (Dziennik + opis sytuacji), plus zrzut źródła HTML z aktywnym DEBUG.
Najważniejsza informacja przy diagnozie: treść z tokenem (HTML), mapowanie tokenu (id produktu/kombinacji), wersja PS i PHP, logi modułu.
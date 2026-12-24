# LimeControl MCP: połącz LimeSurvey z systemami AI

[English](README.en.md) · [Deutsch](README.de.md)

Darmowa wtyczka, która dodaje do LimeSurvey Community Edition serwer [MCP](https://modelcontextprotocol.io/) (Model Context Protocol) tylko do odczytu. Asystenci i agenci AI, także wewnętrzni, mogą odczytać strukturę ankiety, statystyki i, jeśli na to pozwolisz, pojedyncze odpowiedzi.

- **Bez hasła administratora.** Każdy system AI dostaje własny token, ograniczony do zaznaczonych ankiet. Token wygasa i można go unieważnić.
- **Tylko odczyt.** Żadne narzędzie niczego nie zmienia, nie wysyła ani nie usuwa.
- **Bez dodatkowych usług.** Serwer jest wtyczką: nie potrzebuje Node.js, Pythona ani Dockera. RemoteControl może pozostać wyłączony.

Wersja 0.1.0 to wczesne wydanie. Przeszła testy automatyczne na czystych instalacjach LimeSurvey 6.15.12 i 7.10.0 z MariaDB i PostgreSQL (PHP 8.3). Nie była jeszcze używana produkcyjnie.

## Instalacja

1. Pobierz `LimeControlMcp-0.1.0.zip` z [limecontrol.eu](https://limecontrol.eu/wtyczki.html#LimeControlMcp) albo z [wydań na GitHubie](https://github.com/lukasz5/limecontrol-mcp/releases). Nie rozpakowuj pliku.
2. W LimeSurvey otwórz *Konfiguracja → Wtyczki → Prześlij i zainstaluj*, potem włącz **LimeControlMcp**.
3. Otwórz ustawienia wtyczki i kliknij *Zarządzaj tokenami dostępu* (tylko superadministrator).
4. Utwórz token: wybierz ankiety, poziom dostępu i termin ważności. Skopiuj token, bo pojawia się tylko raz.

Wymaga LimeSurvey CE 6.15+ lub 7.10+. Używaj HTTPS.

## Poziomy dostępu

| Poziom | Narzędzia | Co odczyta system AI |
| --- | --- | --- |
| Struktura | `list_surveys`, `get_survey` | Pytania, opcje odpowiedzi, warunki. Bez odpowiedzi |
| Struktura i statystyki | + `get_response_summary`, `get_question_statistics` | Liczebności, procenty, średnia, mediana, zakres. Teksty i daty są tylko liczone |
| Pojedyncze odpowiedzi bez tekstów | + `list_responses` | Każda ukończona odpowiedź: wybory, liczby, daty |
| Pojedyncze odpowiedzi z tekstami | te same | Także wszystko, co wpisali respondenci |

Na żadnym poziomie wtyczka nie zwraca kodów uczestników, adresów IP, adresów odsyłających, przesłanych plików ani pytań szyfrowanych.

Statystyki pytania są ukrywane poniżej minimalnej liczby odpowiedzi (domyślnie 5). Zmniejsza to ryzyko rozpoznania osoby, ale **nie anonimizuje danych**: pojedyncza opcja może mieć jedną odpowiedź, a zakres liczb pokazuje wartości skrajne.

## Połączenie klienta

Adres serwera jest na stronie z tokenami. Przy domyślnym formacie adresów wygląda tak:

```
https://twoj-serwer/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp
```

„Unsecure” to nazwa, której LimeSurvey używa dla adresów bez sesji logowania. Każde zapytanie i tak wymaga tokenu.

Claude Code:

```bash
claude mcp add --transport http limesurvey "https://twoj-serwer/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp" --header "Authorization: Bearer lcmcp_TWOJ_TOKEN"
```

Inne klienty z obsługą Streamable HTTP i własnych nagłówków potrzebują tych samych dwóch wartości: adresu i nagłówka `Authorization: Bearer …`. Nazwy ustawień zależą od klienta. Klienty, które logują się wyłącznie przez OAuth, nie połączą się z tą wersją.

### Bez klienta MCP

To zwykły JSON przez HTTP, więc zapytanie wyśle dowolny skrypt:

```bash
curl -s "https://twoj-serwer/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp" \
  -H "Authorization: Bearer lcmcp_TWOJ_TOKEN" -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"get_question_statistics","arguments":{"survey_id":123456}}}'
```

Dane są w `result.structuredContent`.

## Zanim podłączysz prawdziwe dane

- Wszystko, co może odczytać token, trafia do podłączonego systemu AI. Sprawdź, gdzie przetwarza on dane i czy respondenci zostali o tym poinformowani.
- Respondent może wpisać w pole tekstowe polecenie dla AI (prompt injection). Serwer przekazuje modelowi, że odpowiedzi są danymi, ale to nie jest gwarancja. Agentowi, który czyta teksty, nie dawaj prawa do wysyłania wiadomości ani zmian w innych systemach bez zatwierdzenia.
- Zacznij od poziomu *Struktura i statystyki*. Do większości podsumowań wystarczy.

## Ograniczenia tej wersji

- Tylko odczyt; wtyczka nie tworzy ankiet. Do zapisu użyj [RemoteControl 2](https://www.limesurvey.org/manual/RemoteControl_2_API).
- Odpowiedzi mają tylko aktywne ankiety. Zarchiwizowane tabele odpowiedzi nie są dostępne.
- Statystyki obejmują ukończone odpowiedzi, bez filtrów i tabel krzyżowych.
- 120 zapytań na minutę na token, do 100 odpowiedzi w zapytaniu, teksty przycinane do 2000 znaków.
- Obsługiwane wersje protokołu: 2026-07-28, 2025-11-25 i 2025-06-18. Tylko narzędzia, bez zasobów, promptów i strumieniowania.

Jeśli każde zapytanie zwraca 401, serwer WWW może usuwać nagłówek `Authorization`. Wyślij wtedy token w `X-Api-Key`.

Wtyczka zakłada jedną tabelę, `limecontrolmcp_tokens`, ze skrótami tokenów. Nie zapisuje pytań ani odpowiedzi.

## Rozwój

```bash
php tests/unit.php
python3 scripts/package.py
python3 tests/integration/run.py --tree /sciezka/do/rozpakowanego/limesurvey --engine mariadb
```

Test integracyjny kopiuje LimeSurvey, instaluje ZIP w przeglądarce i zakłada własną bazę, którą na końcu usuwa.

## Licencja

GPL-2.0-or-later. LimeSurvey jest zastrzeżonym znakiem towarowym LimeSurvey GmbH. LimeControl jest niezależnym projektem i nie jest powiązany z LimeSurvey GmbH.

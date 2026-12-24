# Bezpieczeństwo / Security

Zgłoszenia wyślij prywatnie na [info@strefabadan.pl](mailto:info@strefabadan.pl). Podaj wersje wtyczki, LimeSurvey i PHP oraz kroki odtworzenia na fikcyjnej ankiecie.

Report issues privately to [info@strefabadan.pl](mailto:info@strefabadan.pl). Include the plugin, LimeSurvey and PHP versions and reproduction steps on a synthetic survey.

## Model zagrożeń / Threat model

- Tokeny mają 256 losowych bitów, a w bazie jest tylko skrót SHA-256. / Tokens carry 256 random bits; the database holds only a SHA-256 hash.
- Token działa tylko dla wybranych ankiet. Odpowiedź dla ankiety niedozwolonej i nieistniejącej jest taka sama. / A token reaches only the chosen surveys; forbidden and missing surveys give the same answer.
- Usunięcie ankiety usuwa ją z tokenów, więc nowa ankieta o tym samym numerze nie odziedziczy dostępu. / Deleting a survey removes it from tokens, so a new survey with the same number inherits no access.
- Tokenami zarządza tylko superadministrator; formularze mają token CSRF, a strona CSP bez skryptów. / Only super administrators manage tokens; forms carry a CSRF token and the page has a script-free CSP.
- Zapytania z obcym nagłówkiem Origin są odrzucane. Limit to 120 zapytań na minutę na token. / Requests with a foreign Origin are refused. The limit is 120 requests per minute per token.
- Kolumny o nieznanym typie są traktowane jak tekst. / Columns of an unknown type are treated as free text.
- Poza zakresem: co system AI zrobi z odczytanymi danymi i prompt injection w odpowiedziach respondentów. / Out of scope: what the AI system does with the data, and prompt injection in respondents' answers.

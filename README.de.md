# LimeControl MCP: LimeSurvey mit KI-Systemen verbinden

[Polski](README.md) · [English](README.en.md)

Ein kostenloses Plugin, das die LimeSurvey Community Edition um einen [MCP](https://modelcontextprotocol.io/)-Server (Model Context Protocol) ergänzt. KI-Assistenten und Agenten, auch interne, können Umfragestruktur, Statistiken und, wenn Sie es erlauben, einzelne Antworten lesen. Mit gesonderter Erlaubnis bereiten sie auch einen Umfrageentwurf vor.

- **Ohne Administratorpasswort.** Jedes KI-System erhält ein eigenes Token für die ausgewählten Umfragen. Token laufen ab und lassen sich widerrufen.
- **Standardmäßig nur Lesezugriff.** Mit einer Erlaubnis im Token kann die KI inaktive Umfragen anlegen und bearbeiten. Kein Werkzeug aktiviert eine Umfrage, versendet Einladungen oder löscht etwas.
- **Kein zusätzlicher Dienst.** Der Server ist ein Plugin: kein Node.js, Python oder Docker. RemoteControl kann ausgeschaltet bleiben.

Version 0.2.0 ist eine frühe Veröffentlichung. Sie hat automatische Tests auf frischen Installationen von LimeSurvey 6.15.12 und 7.10.0 mit MariaDB und PostgreSQL bestanden (PHP 8.3). Produktiv wurde sie noch nicht eingesetzt.

## Installation

1. Laden Sie `LimeControlMcp-0.2.0.zip` von [limecontrol.eu](https://limecontrol.eu/de/plugins.html#LimeControlMcp) oder aus den [Releases](https://github.com/lukasz5/limecontrol-mcp/releases) herunter. Entpacken Sie die Datei nicht.
2. Öffnen Sie in LimeSurvey *Konfiguration → Plugins → Hochladen & installieren* und aktivieren Sie **LimeControlMcp**.
3. Öffnen Sie die Plugin-Einstellungen und klicken Sie auf *Zugriffstoken verwalten* (nur Superadministratoren).
4. Erstellen Sie ein Token: Umfragen, Zugriffsstufe und Ablauf wählen. Kopieren Sie das Token, es wird nur einmal angezeigt.

Benötigt LimeSurvey CE ab 6.15 oder ab 7.10. Verwenden Sie HTTPS.

## Zugriffsstufen

| Stufe | Werkzeuge | Was das KI-System lesen kann |
| --- | --- | --- |
| Struktur | `list_surveys`, `get_survey` | Fragen, Antwortoptionen, Bedingungen. Keine Antworten |
| Struktur und Statistik | + `get_response_summary`, `get_question_statistics` | Anzahlen, Prozente, Mittelwert, Median, Spannweite. Texte und Datumsangaben werden nur gezählt |
| Einzelne Antworten ohne Texte | + `list_responses` | Jede abgeschlossene Antwort: Auswahl, Zahlen, Datumsangaben |
| Einzelne Antworten mit Texten | dieselben | Zusätzlich alles, was Befragte eingegeben haben |

Auf keiner Stufe werden Zugangscodes, IP-Adressen, Referrer, hochgeladene Dateien oder verschlüsselte Fragen ausgegeben.

Die Statistik einer Frage wird unterhalb einer Mindestzahl an Antworten zurückgehalten (Standard: 5). Das senkt das Risiko, Personen zu erkennen, **anonymisiert die Daten aber nicht**: Eine Option kann trotzdem nur eine Antwort haben, und die Spannweite zeigt die Extremwerte.

## Umfrageentwürfe

Aktivieren Sie im Token *Erstellen und Bearbeiten von Entwürfen erlauben*. Das KI-System erhält dann sechs weitere Werkzeuge: `create_survey`, `update_survey`, `add_group`, `update_group`, `add_question` und `update_question`.

- Sie wirken nur auf inaktive Umfragen: mit dem Token erstellte und darin markierte. Ein Mensch prüft und aktiviert den Entwurf in LimeSurvey.
- Eigentümer einer neuen Umfrage ist der Administrator, der das Token erstellt hat.
- Texte werden als reiner Text gespeichert. HTML, Skripte, Platzhalter und Ausdrücke in `{}` werden nicht als Code angenommen. In LimeSurvey formatierte Texte überschreiben die Werkzeuge nicht.
- Es gibt 18 Fragetypen, darunter Listen, Mehrfachauswahl, Matrizen, Rangfolge, Zahlen, Datum und Text. Eine Frage kann von der Antwort auf eine frühere Auswahlfrage abhängen.
- Löschen, Umsortieren, Ändern von Fragetyp oder Fragecode und zusätzliche Sprachen bleiben in LimeSurvey.
- Ein Token mit Entwürfen kann nicht die Stufe *Einzelne Antworten mit Texten* haben, damit eine Anweisung in einer Antwort keine Umfrage verändert.
- Ein Token kann höchstens 20 Umfragen in 24 Stunden anlegen. Die Token-Seite zeigt die letzten 50 Änderungen.

## Client verbinden

Die Adresse des Servers steht auf der Token-Seite. Beim Standardformat lautet sie:

```
https://ihr-server/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp
```

„Unsecure“ heißen in LimeSurvey Adressen ohne Anmeldesitzung. Jede Anfrage braucht trotzdem das Token.

Claude Code:

```bash
claude mcp add --transport http limesurvey "https://ihr-server/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp" --header "Authorization: Bearer lcmcp_IHR_TOKEN"
```

Andere Clients mit Streamable HTTP und eigenen Headern brauchen dieselben zwei Werte: die Adresse und den Header `Authorization: Bearer …`. Die Namen der Einstellungen hängen vom Client ab. Clients, die sich nur per OAuth anmelden, können diese Version nicht nutzen.

### Ohne MCP-Client

Es ist gewöhnliches JSON über HTTP, jedes Skript kann es aufrufen:

```bash
curl -s "https://ihr-server/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp" \
  -H "Authorization: Bearer lcmcp_IHR_TOKEN" -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"get_question_statistics","arguments":{"survey_id":123456}}}'
```

Die Daten stehen in `result.structuredContent`.

## Bevor Sie echte Daten verbinden

- Alles, was das Token lesen kann, gelangt an das verbundene KI-System. Prüfen Sie, wo es Daten verarbeitet und ob die Befragten darüber informiert wurden.
- Befragte können Anweisungen an die KI in ein Textfeld schreiben (Prompt Injection). Der Server weist das Modell an, Antworten als Daten zu behandeln, eine Garantie ist das nicht. Geben Sie einem Agenten, der Texte liest, kein Recht, ohne Freigabe Nachrichten zu versenden oder andere Systeme zu ändern.
- Beginnen Sie mit *Struktur und Statistik*. Für die meisten Zusammenfassungen genügt das.

## Grenzen dieser Version

- Schreiben ist nur bei Entwürfen möglich. Für Aktivierung, Teilnehmer und Einladungen nutzen Sie LimeSurvey oder [RemoteControl 2](https://www.limesurvey.org/manual/RemoteControl_2_API).
- Nur aktive Umfragen haben lesbare Antworten. Archivierte Antworttabellen sind nicht verfügbar.
- Statistiken umfassen abgeschlossene Antworten, ohne Filter und Kreuztabellen.
- 120 Anfragen pro Minute und Token, bis zu 100 Antworten pro Anfrage, Texte werden nach 2000 Zeichen gekürzt.
- Unterstützte Protokollversionen: 2026-07-28, 2025-11-25 und 2025-06-18. Nur Werkzeuge, keine Ressourcen, Prompts oder Streams.

Wenn jede Anfrage 401 liefert, entfernt der Webserver möglicherweise den Header `Authorization`. Senden Sie das Token dann in `X-Api-Key`.

Das Plugin legt zwei Tabellen an: `limecontrolmcp_tokens` mit Hashwerten der Token und `limecontrolmcp_log` mit dem Änderungsprotokoll (Zeit, Token, Umfrage, Titel oder Code des geänderten Elements). Das Protokoll wird nicht automatisch gelöscht. Antworten der Befragten kopiert das Plugin nicht.

Update von 0.1.0: Laden Sie die neue ZIP-Datei wie bei der Installation hoch. Vorhandene Token funktionieren weiter und lesen weiterhin nur.

## Lizenz

GPL-2.0-or-later. LimeSurvey ist eine eingetragene Marke der LimeSurvey GmbH. LimeControl ist ein unabhängiges Projekt und nicht mit der LimeSurvey GmbH verbunden.

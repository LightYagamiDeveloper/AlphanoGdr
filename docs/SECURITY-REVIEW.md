# Revisione sicurezza SRM (2026-12-21)

Ambito: occorrenze di `innerHTML`/`outerHTML`/`document.write`/`insertAdjacentHTML` nel codice
applicativo (98 righe in 31 file, esclusi `vendor/`, `js/vendor/`, `docs/`, `tests/`) e URL
controllati dall'utente passati a client HTTP. Nessuna soppressione introdotta.

## Esito sintetico

| Segnalati | Veri | Corretti | Falsi positivi | Test |
|---:|---:|---:|---:|---|
| 98 sink + 6 flussi URL→HTTP | 1 | 1 | 97 sink + 6 flussi | phpunit 73 test OK, node --test 8 test OK |

## Finding reale corretto

| File:riga | Problema | Soluzione |
|---|---|---|
| `statistiche/master.php:202` | Il nome del master (colonna `utenti.nome`) era concatenato grezzo in `innerHTML`. Alla registrazione il nome è vincolato a `[A-Za-z][\w]{2,19}` (`adduser.php:6`), ma `adminSetNome()` (`libs/libadmin.inc.php:160-189`) accetta qualunque stringa fino a 50 caratteri: un nome con markup veniva eseguito nella pagina statistiche di ogni master. | Il rendering usa `masterNameHtml()` (nuovo `js/master-stats.js`), che codifica `& < > " '`. Regressione in `tests/js-behavior.test.cjs` (nome con `<img onerror>`, `&`, apici, null). |

## Falsi positivi: motivazioni

### Codice morto - nessun flusso di dati
- `js/chats.js:14,15,49,63`: l'array globale `righe` e l'oggetto `umori` non vengono mai popolati
  (nessuna assegnazione in tutto il repository, `ShowChat()` mai invocata; il file è incluso da
  `chat/index.php:33`). I `while(righe.length)` non eseguono mai il ramo `innerHTML`.

### HTML generato lato server e già sanificato
- `js/chat-view.js:12,13`: `message.body` proviene dalle righe chat costruite con
  `alphanoChatText()` (`libs/chat-format.inc.php:9`, `htmlspecialchars`+`nl2br` per ogni testo
  utente), con comandi Master passati da `htmlentities` (`chat/libs/chat-logic.inc.php:125,157,167,219`)
  e messaggi IA generati server-side.
- `js/session-archive.js:6`: il JSON del replay è codificato con `JSON_HEX_*`
  (`templates/sessions/log.php:7`) e `msg`/`body` sono sanificati con `alphanoSanitizeHtml`
  (`libs/session-archive.inc.php:56-57`).
- `js/mail-workspace.js:10,11`: `data.html` è prodotto da `templates/mail/thread-messages.php`:
  corpo/firma/storico passano da `processText()` → `alphanoSanitizeHtml()`
  (`libs/mail-presentation.inc.php:58-60,92-105`), autore e oggetto con `htmlspecialchars`.
- `js/posta.js:25`: tutti i campi sono escapati lato server (`libs/mail-presentation.inc.php:24-31`,
  compreso `oggetto`) o con `mailEsc`; gli id sono interi.
- `control.php:173`: il contenuto passa da `$jsEncode` (`JSON_HEX_TAG|AMP|APOS|QUOT`) e da
  `processText()` (sanificato) / `htmlentities`; non è possibile uscire dal contesto.
- `js/main.js:214`: risposta same-origin di `/mappa.php` (server fidato).
- `js/live-list.js:23`: `patchLiveList()` riceve solo HTML già escapato dai chiamanti
  (`js/app.js:356`, `js/notifications.js:75,82`).

### Escapato al sink con helper locale (esc/escapeHtml/mailEsc/tradeEscape/commerceEscape/escapeStatus/Number)
- `js/app.js:61,120,243,270,306,445`
- `js/board-games.js:21,23,28,33,34,48,55`
- `js/board-games-admin.js:5,7` (chiavi impostazioni fisse, valori numerici/booleani)
- `js/presence.js:38,41` (helper in `js/presence-view.js:3-18`)
- `js/search.js:23`, `js/ricerca.js:102`
- `js/city/assemblea.js:93,127,152,205,230,233,245`
- `js/trasferimenti.js:64,89,161,168,172,174,178,185,219,231,248,254,262`
- `js/commerce-thread.js:8`, `js/corporazioni/trasferimenti.js:88`
- `js/inbox.js:24,51`, `js/game-status.js:21`, `js/admin/incarichi.js:13-16`
- `js/admin/bacheche.js:24,32,34,37,42,46,61`: campi escapati; `board.descrizione` (34,41) è HTML
  dell'editor Quill inserito solo nel pannello amministrativo, accessibile a `admin`/`sindaco`
  (`api/admin/bacheche.php:34-39`) e mai mostrato nel forum pubblico.
- `js/admin/utenti.js:18,84,205`: solo reset e messaggi statici.

### Template statico o dato non HTML
- `admin/ferite.php:385`: opzione statica (le voci usano `new Option`, testo).
- `assets/portal.js:27,43,49`: messaggi statici di errore/caricamento.
- `js/registration-wizard.js:10`: markup statico.
- `js/panImage.js:41`: pulsanti statici.
- `js/global.js:78`: svuotamento.
- `js/main.js:36,57,112,121,145,173,178,193`: menu/audio/modale statici; `145` interpola
  `Number(temperatura)`.
- `js/item-engine.js:2,3`: i dati vanno in `textContent` o `new Option`.
- `js/mail-workspace.js:7,16,22`: chiavi fisse locali, numeri, testi statici.
- `js/posta.js:33`: markup statico.

### Sola lettura, non sink
- `js/manuali.js:61`, `js/group-proposal.js:8`: `quill.root.innerHTML` viene letto e inviato al
  server in un campo del form; nessun nodo DOM viene scritto con quella stringa.

### Sink generico con chiamanti vincolati
- `js/global.js:58` (`MostraDescrizione`): i chiamanti passano nomi di variabile JS che rispettano
  `ALPHANO_REGEX_JS_VAR` (`libs/libpg.inc.php:3`) o stringhe statiche.

## URL controllati dall'utente → client HTTP

Tutti i flussi verificati hanno validazione o provenienza fidata; nessuna modifica necessaria:

| Flusso | Verifica |
|---|---|
| `libs/web-push.inc.php:62-72,128` | `alphanoPushEndpoint()`: solo `https`, host in allowlist (FCM/Mozilla/Windows/Apple), niente userinfo, porta 443, path obbligatorio. Endpoint ri-validato prima dell'invio. |
| `libs/ai.inc.php:207-211` | `$base` è il pin locale `http://127.0.0.1:*` (`libs/ai-local-model.inc.php:17,56`) oppure `ai_url` amministrativo validato (schema http/https, host obbligatorio, niente userinfo/query/fragment: `libs/engine-settings.inc.php:36`). |
| `libs/ai-local-model.inc.php:75` | `$config['url']` validato con `^http://127\.0\.0\.1:\d{2,5}$`. |
| `equip/equip.php:118` | `Location` composta solo da id interi e costante. |
| `libs/runtime-setup.inc.php:74` | `$install` calcolato da `alphanoRuntimeInstallUrl()`, non da input. |
| fetch JS | Sempre path same-origin relativi (`/api/...`, `/chat/...`) costruiti con `encodeURIComponent`; le navigazioni verso URL esterni hanno controllo di origine (`js/ui-dialog.js:23,56`, `js/inbox.js:21-22`, `js/runtime.js:25-32`). |

Nessun `document.write` o `outerHTML` nel codice applicativo (solo in `js/vendor/quill` e nei report PHPUnit).

## Verifiche eseguite

```
php vendor/bin/phpunit            -> OK (73 tests, 196 assertions)
node --test tests/js-behavior.test.cjs -> OK (8 tests)
php -l statistiche/master.php    -> OK
```

Nota fuori ambito: `tests/syntax.py` si interrompe su un errore preesistente in
`libs/media-assets.inc.php:23` (`try` senza `catch`/`finally`), già presente in `origin/main` e non
toccato da questa revisione.

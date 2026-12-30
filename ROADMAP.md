---
repo: LightYagamiDeveloper/AlphanoGdr
tags: [roadmap]
---
# Roadmap

## Obiettivo

Motore open source per giochi di ruolo testuali via browser, in PHP e MySQL, installabile anche su hosting condiviso senza Composer, SSH o import manuale di SQL.

Stato aggiornato al 2026-11-21. Fonti: README, codice e comandi di verifica eseguiti.

## Fatto recente

- AlphanoGdr V1.0: pacchetto hosting `AlphanoGdr-V1.0-hosting.zip`, installazione guidata dal browser.
- Verifiche: `php -l` su 489 file PHP (0 errori), `python3 tests/syntax.py` su 620 file (0 errori), `tests/http-context.php`, `runtime-requirements`, `board-engines`, `recording-format` tutti superati, `composer audit --locked` senza vulnerabilità note.
- GitHub Action pinnate a SHA-256 con `permissions: contents: read`.

## In corso

- PR #94 aperta: Node 26 nel workflow di verifica.
- `tests/release_audit.py`: il comando non completa l'esecuzione in 300 secondi (NON VERIFICATO).

## Prossimi passi

1. Completare l'esecuzione di `tests/release_audit.py` e correggere eventuali problemi di rilascio.
2. Eseguire il flusso di packaging (`bin/package.py`) e il test di installazione del pacchetto in un ambiente pulito.
3. Verificare l'installazione guidata su un database MySQL reale, oltre alla verifica dello schema.
4. Aggiornare `CITATION.cff` con tutti gli autori storici dichiarati nel README.
5. Major arretrata: PHP 8.6 è ora la linea corrente (il progetto dichiara 8.4/8.5), da valutare con l'ambiente di test.

## Problemi noti

- `tests/release_audit.py` non verificato per timeout.
- TODO residui nel JavaScript di terze parti incluso (`js/vendor`), non nel codice del progetto.

## Blocchi

- Database MySQL reale e un ambiente pulito per il test d'installazione.
- Tempo di esecuzione del release audit.

## Obiettivi

- Mantenere il pacchetto hosting installabile senza strumenti da terminale.
- Mantenere la compatibilità PHP 8.4/8.5 e il database MySQL 8.0.
- Mantenere zero vulnerabilità note nelle dipendenze Composer.

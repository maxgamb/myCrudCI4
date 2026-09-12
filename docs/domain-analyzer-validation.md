# Domain Analyzer: verifica di validità e schemi indipendenti

## Intervento

Riconoscimento delle coppie valid_from/valid_to ed effective_from/effective_to,
anche camelCase/PascalCase. Nessun cambiamento ai pesi Master/Lookup.
Le date di validità sono indizi temporali, non prova di ownership o di un evento.

## Diagnosi dbdeployer (schema sintetico)

- salaries: PK autonumerica, quattro attributi propri, una FK verso employees
  con ON DELETE CASCADE, nessun figlio. Prima: Dependent 8, Master 6,
  Transactional 1. Dopo: Transactional 12, Dependent 8, Master 6.
  Il punteggio Dependent conserva +3 FK, +2 prevalenza riferimenti uscenti,
  +3 cascade. Transactional riceve +4 lifecycle, +1 payload, +4 singolo genitore
  con data e payload aggiuntivo, +3 coppia temporale. Confidence HIGH; root 13/20.
- skills e job_titles: Master 7 (3 riferimenti +2 payload +2 PK), Lookup 6
  (4 forma compatta +2 assenza lifecycle). Confidence LOW; nessuna modifica.
- leave_types: tre attributi, leave_type_name, description, paid.
  Master 12 = 3 riferimenti +4 payload +2 PK +3 autonomia.
  Lookup 2: non si attiva il bonus delle tabelle con uno/due attributi.
  Confidence HIGH calcolata dal distacco, non probabilità di correttezza semantica.
- Gli altri 14 ruoli rimangono invariati. Il documento descrittivo GPT non è
  stato usato come autorità per imporre etichette.

## Northwind: prova offline indipendente (risultati prima della correzione geografica)

Fonte: https://github.com/dalers/mywind/blob/master/northwind.sql
Download: https://raw.githubusercontent.com/dalers/mywind/master/northwind.sql
Data verifica: 2026-09-12.
SHA-256 del DDL scaricato: `04db6a33deb6b0ca914abee4e67388f3144caca2f08eedb67b5f57f47d0cdfe6`.

La fixture contiene solo metadati estratti dal DDL MyWind di dalers. Verificata
la corrispondenza di tutte le 20 CREATE TABLE e tutte le 21 FOREIGN KEY con gli
oggetti estratti. Non è stato eseguito SQL né creato un database Northwind.
È una verifica del classificatore sui metadati, non un test d'importazione MySQL.

| Tabella | Ruolo ottenuto | Confidence | Lifecycle riconosciuto |
|---|---|---|---|
| customers | master | high | state_province |
| employees | master | high | state_province |
| privileges | lookup | medium | — |
| employee_privileges | pivot | high | — |
| inventory_transaction_types | lookup | medium | — |
| shippers | master | high | state_province |
| orders_tax_status | lookup | medium | tax_status_name |
| orders_status | lookup | medium | status_name |
| orders | master | low | order_date, shipped_date, ship_state_province, paid_date, tax_status_id, status_id |
| products | master | high | — |
| purchase_order_status | lookup | medium | status |
| suppliers | master | high | state_province |
| purchase_orders | transactional | medium | submitted_date, creation_date, status_id, expected_date, payment_date, approved_date |
| inventory_transactions | transactional | high | transaction_created_date, transaction_modified_date |
| invoices | transactional | high | invoice_date, due_date |
| order_details_status | lookup | medium | status_name |
| order_details | transactional | medium | status_id |
| purchase_order_details | master | low | — |
| sales_reports | master | low | — |
| strings | master | low | — |

## Problemi aperti, senza ulteriori tarature

- orders resta Master con confidence LOW: il payload descrittivo compete con
  gli indizi transazionali. Non considerare questo risultato una validazione positiva.
- RISOLTO: state_province e ship_state_province erano falsi positivi geografici; ora sono esclusi da stateFields e lifecycleFields, anche nelle varianti camelCase/PascalCase. La tabella sopra conserva i risultati della verifica iniziale.
- status_id e nomi di catalogo come status_name sono anch'essi raccolti fra
  i segnali di stato: occorre distinguere ruolo della colonna e contesto.
- purchase_order_details resta Master LOW; attributi e relazioni vanno studiati
  prima di introdurre altre regole per i dettagli.

I test Northwind registrano questi limiti esplicitamente come comportamento
attuale. Andranno aggiornati quando si correggeranno i problemi, non usati per
conservare errori come requisiti funzionali.

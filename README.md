# Invoice Assistant

The invoice engine behind a WhatsApp operations assistant. The team drops event or order details into a WhatsApp group; an AI assistant turns them into a quote, a contract or — through this engine — a Brazilian electronic invoice (**NF-e, model 55**) with its XML and DANFE PDF.

> **Portfolio snapshot.** This is a sanitised copy of an earlier version, published for portfolio review. It contains no secrets, customer data or production configuration; names, companies, phones and addresses were replaced with fictional placeholders. The current source stays private — happy to walk through a later revision on a call.

## Overview

Issuing an NF-e by hand means filling a long government form for every sale. This engine wraps the whole flow behind one authenticated HTTPS endpoint, so the assistant only has to send a small JSON payload:

1. validate the order and the customer's tax ID,
2. pick the right CFOP (same-state vs inter-state sale) and tax groups,
3. allocate the next invoice number safely,
4. build and sign the NF-e XML with the company's A1 certificate,
5. submit it to the tax authority (SEFAZ) and return the access key, XML and DANFE.

- The tax authority authorised live invoices (**cStat 100**) on 4 November 2026.
- The test suite passes **25/25** (123 assertions) on PHP 8.4.

This repository contains the engine (an earlier "phase A" build, test environment by default). The WhatsApp assistant prompts and contract templates are company-specific and are **not** included. Domain names in the code follow the Brazilian tax vocabulary (`emitir`, `destinatário`, `CFOP`, `DANFE`).

## Features

- **HTTPS API** — `GET /health`, `GET /nfe/proximo?serie=N` (next number) and `POST /nfe/emitir` (issue), protected by a bearer token.
- **CFOP resolver** — same-state (5xxx) vs inter-state (6xxx) defaults, per-item overrides, and rejection of inbound or mismatched CFOPs.
- **Inter-state consumer sales** — DIFAL handling for final consumers in another state.
- **Number sequencer** — file-locked sequence per series, with manual override that advances and returns numbers.
- **Safe by default** — runs in the test environment (`tpAmb=2`); production requires an explicit flag. Without a certificate it builds the XML in dry-run mode and never calls SEFAZ.
- **No secret leaks** — `/health` never exposes secrets, error messages are redacted, and a repo-guard test fails if `.env.example` contains real values or the source embeds a certificate path.
- **DANFE** — PDF rendering of the authorised invoice.

## Architecture

![Sequence diagram](docs/screenshots/architecture.png)

```mermaid
sequenceDiagram
  participant Ops as Operations team (WhatsApp group)
  participant Agent as AI assistant
  participant API as Invoice engine (PHP HTTPS API)
  participant Tax as Tax authority web service (SEFAZ)
  Ops->>Agent: Order / event details
  Agent->>API: POST /emitir (JSON, bearer token)
  API->>API: Validate · resolve CFOP · build NF-e XML
  API->>Tax: Sign with A1 certificate & submit
  Tax-->>API: Authorisation protocol (cStat 100)
  API-->>Agent: Access key · XML · DANFE PDF
  Agent-->>Ops: Invoice PDF + summary
```

## Tech stack

PHP 8.2+, [sped-nfe](https://github.com/nfephp-org/sped-nfe) and [sped-da](https://github.com/nfephp-org/sped-da) (NFePHP), PHPUnit 11. No framework — a small kernel with typed value objects.

## Screenshots

The engine has no UI, and real invoices contain tax IDs, so this repository shows the request flow above instead. Sample payloads with fictional data are in [`examples/`](examples/):

- [`emitir-request.json`](examples/emitir-request.json) — same-state sale to a consumer
- [`emitir-request-outra-uf.json`](examples/emitir-request-outra-uf.json) — inter-state sale
- [`emitir-response.json`](examples/emitir-response.json) — dry-run response with the generated XML

## Setup

Prerequisites: PHP 8.2+ with curl, dom, gd, mbstring, openssl, soap and zlib; Composer.

```bash
git clone https://github.com/felpsdomingues/invoice-assistant.git
cd invoice-assistant
composer install
cp .env.example .env
# Fill in .env:
#   NFE_API_TOKEN=YOUR_API_TOKEN
#   NFE_CERT_PATH=/path/to/your-certificate.pfx
#   NFE_CERT_PASS=YOUR_CERT_PASSWORD
#   NFE_EMIT_CNPJ=YOUR_CNPJ  (and the other NFE_EMIT_* fields)

composer test        # run the PHPUnit suite
composer start       # php -S 0.0.0.0:8741

# Call the API with the bearer token from NFE_API_TOKEN
# (header: Authorization: Bearer <token>)
curl -X POST http://localhost:8741/nfe/emitir \
  -H @auth-header.txt \
  -H "Content-Type: application/json" \
  --data @examples/emitir-request.json
```

## License

[MIT](LICENSE)

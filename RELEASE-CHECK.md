# FeeSync release candidate · 7 December 2026

Local verification used synthetic families, a disposable MySQL 8 instance and a desktop Chrome browser. No school funds were moved.

| Check | Observed result |
|---|---|
| Installation | Both the empty-database bootstrap and upgrade from the previous family-office demo completed, including the Passport client index. The new demo dump imported into a second empty database with 3 students, 3 fees, 1 guardian and 0 receipts. |
| Class collection | Staff signed in, previewed a Class 4 collection, started it twice and issued one fee per selected student. The ledger remained downloadable after closing the collection. |
| Screenshot transport | A locally generated test image produced INR 1,500.00, reference 001234567890, 15 January 2026, 10:42 and the printed payee. Browser traffic contained only same-origin OCR assets and structured report data. An extra request field was rejected. |
| Attribution and access | An unassigned report stayed visible to the school. Only the linked guardian could select the child's fee. A second family could not read the case, receipt or individual statement. |
| Duplicates and exceptions | A lost acknowledgment reused the original report. A same-fee repeat linked to the original. A conflicting sibling claim went to office review. A missing reference and an office question remained associated with the case. Repeated timeout processing created one escalation event. |
| Settlement and documents | Two independent PHP clients approved the same case concurrently. The database recorded one receipt, one confirmation event and one parent notification. The paid ledger, deposit CSV, parent statement PDF and receipt PDF were checked. |
| Channel behavior | The parent MCP tool returned a signed-in portal link. With a simulated Meta transport, a signed WhatsApp image event produced one link reply. The event stored neither the media identifier nor the caption. |
| Release boundary | The school still needs to test its cPanel ingress/logging, supported physical phones, banking-app layouts, actual family usability and any configured delivery provider. Use PILOT.md to record sign-off. |

To reproduce the local tests, see tests/README.md.

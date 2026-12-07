-- In phpMyAdmin select the migrated disposable FeeSync database first.
-- Use a fresh fixture dataset. IDs are intentional and collisions fail the seed.
-- Reserved non-routable fixture phone identifiers; keep all outbound transports faked.
START TRANSACTION;

INSERT INTO students (student_id, full_name, class_section, parent_name, parent_phone) VALUES
('FS-DEMO-A1', 'Demo Asha', '5-A', 'Demo Family A', '000000000001'),
('FS-DEMO-A2', 'Demo Nila', '7-A', 'Demo Family A', '000000000001'),
('FS-DEMO-B', 'Demo Ravi', '6-B', 'Demo Family B', '000000000002'),
('FS-DEMO-C', 'Demo Mira', '6-A', 'Demo Family C', '000000000003'),
('FS-DEMO-D', 'Demo Omar', '8-B', 'Demo Family D', '000000000004'),
('FS-DEMO-E', 'Demo Dev', '9-A', 'Demo Family E', '000000000005');

INSERT INTO fee_invoices (invoice_id, student_id, fee_period, amount_due, due_date, status) VALUES
(91001,'FS-DEMO-A1','December 2026',1500.00,'2026-12-08','Verification_Pending'),
(91002,'FS-DEMO-A2','December 2026',1500.00,'2026-12-08','Pending'),
(91003,'FS-DEMO-B','December 2026',1200.00,'2026-12-03','Verification_Pending'),
(91004,'FS-DEMO-C','December 2026',800.00,'2026-12-03','Verification_Pending'),
(91005,'FS-DEMO-D','December 2026',2450.50,'2026-12-07','Verification_Pending'),
(91006,'FS-DEMO-E','December 2026',900.00,'2026-12-04','Verification_Pending');

INSERT INTO parent_claims (invoice_id, utr_number, claimed_amount) VALUES
(91001,'012345670001',1500.00),
(91003,'012345670003',1200.00),
(91004,'012345670004',799.00),
(91005,'012345670005',2450.50),
(91006,'012345670006',900.00);

COMMIT;

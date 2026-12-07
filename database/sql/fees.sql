SELECT i.invoice_id, s.student_id, s.class_section, s.full_name AS student, i.fee_period, i.amount_due AS amount_inr,
       i.due_date, i.status AS invoice_status,
       (SELECT COUNT(*) FROM feesync_customer_submissions sub
        JOIN parent_claims c ON c.claim_id = sub.claim_id
        WHERE sub.user_id = g.user_id AND c.invoice_id = i.invoice_id) AS my_submissions
FROM feesync_guardians g JOIN students s ON s.student_id = g.student_id
JOIN users u ON u.id = g.user_id AND u.feesync_role = 'parent'
JOIN fee_invoices i ON i.student_id = g.student_id
WHERE g.user_id = ? AND i.invoice_id > ?
ORDER BY i.invoice_id LIMIT 51

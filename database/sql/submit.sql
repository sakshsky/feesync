CREATE PROCEDURE feesync_submit_customer_payment(
    IN p_user BIGINT UNSIGNED, IN p_invoice BIGINT UNSIGNED,
    IN p_utr VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin, IN p_amount DECIMAL(10,2),
    IN p_mime VARCHAR(32), IN p_bytes MEDIUMBLOB
)
SQL SECURITY INVOKER
BEGIN
    DECLARE v_status VARCHAR(32);
    DECLARE v_claim BIGINT UNSIGNED;
    DECLARE v_owner BIGINT UNSIGNED;
    DECLARE v_invoice BIGINT UNSIGNED;
    DECLARE v_amount DECIMAL(10,2);
    DECLARE v_hash CHAR(64);
    DECLARE v_outcome VARCHAR(16) DEFAULT 'submitted';
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
    START TRANSACTION;

    SELECT i.status INTO v_status
    FROM fee_invoices i
    JOIN feesync_guardians g ON g.student_id = i.student_id
    JOIN users u ON u.id = g.user_id AND u.feesync_role = 'parent'
    WHERE i.invoice_id = p_invoice AND u.id = p_user FOR UPDATE;
    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invoice unavailable.';
    END IF;
    IF p_utr IS NULL OR NOT REGEXP_LIKE(p_utr, '^[0-9]{12}$', 'c')
       OR p_amount IS NULL OR p_amount <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid payment details.';
    END IF;
    IF (p_bytes IS NULL) <> (p_mime IS NULL) OR (p_bytes IS NOT NULL AND
       (OCTET_LENGTH(p_bytes) NOT BETWEEN 1 AND 2097152 OR p_mime NOT IN ('image/png','image/jpeg','application/pdf'))) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid payment proof.';
    END IF;

    SELECT s.claim_id, s.user_id, c.invoice_id, c.claimed_amount, s.proof_hash
      INTO v_claim, v_owner, v_invoice, v_amount, v_hash
      FROM feesync_customer_submissions s JOIN parent_claims c ON c.claim_id = s.claim_id
      WHERE s.utr_number = p_utr FOR UPDATE;

    IF v_claim IS NOT NULL THEN
        IF v_owner <> p_user OR v_invoice <> p_invoice OR v_amount <> p_amount THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reference needs school review.';
        END IF;
        SET v_outcome = 'already_recorded';
        IF p_bytes IS NOT NULL AND v_hash IS NULL AND v_status = 'Verification_Pending' THEN
            UPDATE feesync_customer_submissions SET proof_bytes = p_bytes, proof_mime = p_mime,
                proof_hash = SHA2(p_bytes, 256) WHERE claim_id = v_claim;
            SET v_outcome = 'proof_added';
        ELSEIF p_bytes IS NOT NULL AND NOT (v_hash <=> SHA2(p_bytes,256)) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existing submission needs school review.';
        END IF;
    ELSE
        IF v_status NOT IN ('Pending','Verification_Pending') OR
           EXISTS (SELECT 1 FROM parent_claims WHERE utr_number = p_utr) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission needs school review.';
        END IF;
        INSERT INTO parent_claims(invoice_id, utr_number, claimed_amount, created_at, updated_at)
        VALUES (p_invoice,p_utr,p_amount,NOW(),NOW());
        SET v_claim = LAST_INSERT_ID();
        INSERT INTO feesync_customer_submissions(claim_id,user_id,utr_number,proof_mime,proof_bytes,proof_hash)
        VALUES (v_claim,p_user,p_utr,p_mime,p_bytes,SHA2(p_bytes,256));
        UPDATE fee_invoices SET status = 'Verification_Pending', updated_at = NOW() WHERE invoice_id = p_invoice;
        SET v_status = 'Verification_Pending';
    END IF;
    COMMIT;
    SELECT v_claim AS claim_id, p_invoice AS invoice_id, v_status AS invoice_status, v_outcome AS outcome;
END

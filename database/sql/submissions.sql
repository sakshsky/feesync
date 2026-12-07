CREATE TABLE IF NOT EXISTS feesync_customer_submissions (
    claim_id BIGINT UNSIGNED PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    utr_number CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    proof_mime VARCHAR(32) NULL,
    proof_bytes MEDIUMBLOB NULL,
    proof_hash CHAR(64) NULL,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (claim_id) REFERENCES parent_claims(claim_id)
) ENGINE=InnoDB

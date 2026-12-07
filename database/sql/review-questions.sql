CREATE TABLE fee_review_questions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    claim_id BIGINT UNSIGNED NOT NULL,
    staff_id BIGINT UNSIGNED NOT NULL,
    parent_id BIGINT UNSIGNED NOT NULL,
    request_key CHAR(36) NOT NULL UNIQUE,
    question VARCHAR(500) NOT NULL,
    answer VARCHAR(1000) NULL,
    proof_mime VARCHAR(32) NULL,
    proof_bytes MEDIUMBLOB NULL,
    created_at DATETIME NOT NULL,
    answered_at DATETIME NULL,
    INDEX fee_review_parent (parent_id, answered_at),
    FOREIGN KEY (claim_id) REFERENCES parent_claims(claim_id),
    FOREIGN KEY (staff_id) REFERENCES users(id),
    FOREIGN KEY (parent_id) REFERENCES users(id)
) ENGINE=InnoDB

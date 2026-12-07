CREATE TABLE IF NOT EXISTS feesync_guardians (
    user_id BIGINT UNSIGNED NOT NULL,
    student_id VARCHAR(30) NOT NULL,
    PRIMARY KEY (user_id,student_id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (student_id) REFERENCES students(student_id)
) ENGINE=InnoDB

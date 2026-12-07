-- FeeSync sample for a NEW empty MySQL 8 schema. Accounts use private setup links.

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bank_statements` (
  `bank_txn_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `txn_date` date NOT NULL,
  `utr_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `credit_amount` decimal(10,2) NOT NULL,
  `narration` text COLLATE utf8mb4_unicode_ci,
  `matched_invoice_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`bank_txn_id`),
  UNIQUE KEY `bank_statements_utr_number_unique` (`utr_number`),
  KEY `bank_statements_matched_invoice_id_foreign` (`matched_invoice_id`),
  CONSTRAINT `bank_statements_matched_invoice_id_foreign` FOREIGN KEY (`matched_invoice_id`) REFERENCES `fee_invoices` (`invoice_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `bank_statements` DISABLE KEYS */;
/*!40000 ALTER TABLE `bank_statements` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fee_invoices` (
  `invoice_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fee_period` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount_due` decimal(10,2) NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('Pending','Verification_Pending','Paid','Disputed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `receipt_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`invoice_id`),
  KEY `fee_invoices_student_id_foreign` (`student_id`),
  CONSTRAINT `fee_invoices_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `fee_invoices` DISABLE KEYS */;
INSERT INTO `fee_invoices` VALUES (1,'DEMO-201','December tuition',1500.00,'2026-12-08','Pending',NULL,'2026-12-06 05:57:43','2026-12-06 05:57:43'),(2,'DEMO-202','December tuition',1500.00,'2026-12-08','Pending',NULL,'2026-12-06 05:57:43','2026-12-06 05:57:43'),(3,'DEMO-203','December tuition',1850.00,'2026-12-08','Pending',NULL,'2026-12-06 05:57:43','2026-12-06 05:57:43');
/*!40000 ALTER TABLE `fee_invoices` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fee_parent_invitations` (
  `user_id` bigint unsigned NOT NULL,
  `digest` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` timestamp NOT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `fee_parent_invitations_digest_unique` (`digest`),
  CONSTRAINT `fee_parent_invitations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `fee_parent_invitations` DISABLE KEYS */;
/*!40000 ALTER TABLE `fee_parent_invitations` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fee_receipts` (
  `invoice_id` bigint unsigned NOT NULL,
  `bank_txn_id` bigint unsigned DEFAULT NULL,
  `claim_id` bigint unsigned DEFAULT NULL,
  `confirmed_by` bigint unsigned DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `student_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `student_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `school_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fee_period` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `utr` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `paid_on` date NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`invoice_id`),
  UNIQUE KEY `claim_id` (`claim_id`),
  UNIQUE KEY `fee_receipts_utr_unique` (`utr`),
  CONSTRAINT `fee_receipts_claim_fk` FOREIGN KEY (`claim_id`) REFERENCES `parent_claims` (`claim_id`),
  CONSTRAINT `fee_receipts_staff_fk` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`),
  UNIQUE KEY `fee_receipts_bank_txn_id_unique` (`bank_txn_id`),
  CONSTRAINT `fee_receipts_bank_txn_id_foreign` FOREIGN KEY (`bank_txn_id`) REFERENCES `bank_statements` (`bank_txn_id`),
  CONSTRAINT `fee_receipts_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `fee_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `fee_receipts` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fee_wa_accounts` (
  `user_id` bigint unsigned NOT NULL,
  `phone` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `challenge` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `media_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `media_at` timestamp NULL DEFAULT NULL,
  `draft_utr` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `draft_amount` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `fee_wa_accounts_phone_unique` (`phone`),
  CONSTRAINT `fee_wa_accounts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `fee_wa_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `fee_wa_accounts` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fee_wa_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_key` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` text COLLATE utf8mb4_unicode_ci,
  `state` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `created_at` timestamp NOT NULL,
  `updated_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fee_wa_events_event_key_unique` (`event_key`),
  KEY `fee_wa_events_state_index` (`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `fee_wa_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `fee_wa_events` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `feesync_customer_submissions` (
  `claim_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `utr_number` char(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `proof_mime` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proof_bytes` mediumblob,
  `proof_hash` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`claim_id`),
  UNIQUE KEY `utr_number` (`utr_number`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `feesync_customer_submissions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `feesync_customer_submissions_ibfk_2` FOREIGN KEY (`claim_id`) REFERENCES `parent_claims` (`claim_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `feesync_customer_submissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `feesync_customer_submissions` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `feesync_guardians` (
  `user_id` bigint unsigned NOT NULL,
  `student_id` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`user_id`,`student_id`),
  KEY `student_id` (`student_id`),
  CONSTRAINT `feesync_guardians_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `feesync_guardians_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `feesync_guardians` DISABLE KEYS */;
INSERT INTO `feesync_guardians` VALUES (1,'DEMO-201'),(1,'DEMO-202'),(1,'DEMO-203');
/*!40000 ALTER TABLE `feesync_guardians` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `feesync_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `invoice_id` bigint unsigned DEFAULT NULL,
  `event_key` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject` varchar(140) COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` text COLLATE utf8mb4_unicode_ci,
  `mail_status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `available_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `wa_state` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  PRIMARY KEY (`id`),
  UNIQUE KEY `feesync_messages_user_id_event_key_unique` (`user_id`,`event_key`),
  KEY `feesync_messages_invoice_id_foreign` (`invoice_id`),
  KEY `feesync_messages_mail_status_available_at_index` (`mail_status`,`available_at`),
  KEY `feesync_messages_user_id_invoice_id_id_index` (`user_id`,`invoice_id`,`id`),
  KEY `feesync_messages_wa_state_index` (`wa_state`),
  CONSTRAINT `feesync_messages_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`invoice_id`) ON DELETE CASCADE,
  CONSTRAINT `feesync_messages_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `feesync_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `feesync_messages` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'2026_01_01_000000_create_users',1),(2,'2026_01_01_000001_create_fee_system_tables',1),(3,'2016_06_01_000001_create_oauth_auth_codes_table',2),(4,'2016_06_01_000002_create_oauth_access_tokens_table',2),(5,'2016_06_01_000003_create_oauth_refresh_tokens_table',2),(6,'2016_06_01_000004_create_oauth_clients_table',2),(7,'2024_06_01_000001_create_oauth_device_codes_table',2),(8,'2026_12_06_000002_add_customer_mcp',3),(9,'2026_12_06_000003_create_family_messages',3),(10,'2026_12_06_000004_create_fee_office',3),(11,'2026_12_07_000005_enable_staff_payment_confirmation',5),(12,'2026_12_07_000006_create_fee_review_questions',6);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `oauth_access_tokens` (
  `id` char(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `client_id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scopes` text COLLATE utf8mb4_unicode_ci,
  `revoked` tinyint(1) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `oauth_access_tokens_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `oauth_access_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `oauth_access_tokens` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `oauth_auth_codes` (
  `id` char(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `client_id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `scopes` text COLLATE utf8mb4_unicode_ci,
  `revoked` tinyint(1) NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `oauth_auth_codes_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `oauth_auth_codes` DISABLE KEYS */;
/*!40000 ALTER TABLE `oauth_auth_codes` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `oauth_clients` (
  `id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner_type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `owner_id` bigint unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `provider` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `redirect_uris` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `grant_types` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `revoked` tinyint(1) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `oauth_clients_owner_type_owner_id_index` (`owner_type`,`owner_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `oauth_clients` DISABLE KEYS */;
/*!40000 ALTER TABLE `oauth_clients` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `oauth_device_codes` (
  `id` char(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `client_id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_code` char(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `scopes` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `revoked` tinyint(1) NOT NULL,
  `user_approved_at` datetime DEFAULT NULL,
  `last_polled_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `oauth_device_codes_user_code_unique` (`user_code`),
  KEY `oauth_device_codes_user_id_index` (`user_id`),
  KEY `oauth_device_codes_client_id_index` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `oauth_device_codes` DISABLE KEYS */;
/*!40000 ALTER TABLE `oauth_device_codes` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `oauth_refresh_tokens` (
  `id` char(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `access_token_id` char(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `revoked` tinyint(1) NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `oauth_refresh_tokens_access_token_id_index` (`access_token_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `oauth_refresh_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `oauth_refresh_tokens` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `parent_claims` (
  `claim_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` bigint unsigned NOT NULL,
  `utr_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `claimed_amount` decimal(10,2) NOT NULL,
  `screenshot_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`claim_id`),
  KEY `parent_claims_invoice_id_foreign` (`invoice_id`),
  KEY `parent_claims_utr_number_index` (`utr_number`),
  CONSTRAINT `parent_claims_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`invoice_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `parent_claims` DISABLE KEYS */;
/*!40000 ALTER TABLE `parent_claims` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `school_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `school_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Sunrise Public School',
  `qr_image_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `upi_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_details` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `school_settings` DISABLE KEYS */;
INSERT INTO `school_settings` VALUES (1,'FeeSync Demo School',NULL,NULL,'Training only. Use sample transfers.','2026-12-06 05:57:43','2026-12-06 05:57:43');
/*!40000 ALTER TABLE `school_settings` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `students` (
  `student_id` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `full_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `class_section` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `parent_phone` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`student_id`),
  KEY `students_parent_phone_index` (`parent_phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `students` DISABLE KEYS */;
INSERT INTO `students` VALUES ('DEMO-201','Anya Rao','4-A','Demo Rao','000000000020','2026-12-06 05:57:43','2026-12-06 05:57:43'),('DEMO-202','Arun Rao','6-B','Demo Rao','000000000020','2026-12-06 05:57:43','2026-12-06 05:57:43'),('DEMO-203','Tara Rao','8-C','Demo Rao','000000000020','2026-12-06 05:57:43','2026-12-06 05:57:43');
/*!40000 ALTER TABLE `students` ENABLE KEYS */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `feesync_role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'none',
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Parent','family.rao@example.invalid','$2y$12$Fg9jc1Hza0AxzU1x5yoXnumONBaPAbFnJ1bCyJ8UN59M2TQDhc01G','parent',NULL,'2026-12-06 05:57:43','2026-12-06 05:57:43');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
CREATE PROCEDURE `feesync_submit_customer_payment`(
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
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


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
) ENGINE=InnoDB;

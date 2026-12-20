/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `activity_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `log_name` varchar(255) DEFAULT NULL,
  `description` text NOT NULL,
  `subject_type` varchar(255) DEFAULT NULL,
  `subject_id` bigint unsigned DEFAULT NULL,
  `event` varchar(255) DEFAULT NULL,
  `causer_type` varchar(255) DEFAULT NULL,
  `causer_id` bigint unsigned DEFAULT NULL,
  `attribute_changes` json DEFAULT NULL,
  `properties` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `subject` (`subject_type`,`subject_id`),
  KEY `causer` (`causer_type`,`causer_id`),
  KEY `activity_log_log_name_index` (`log_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ad_spends`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ad_spends` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `campaign` varchar(128) NOT NULL COMMENT 'orders.utm_campaign it applies to',
  `source` varchar(64) DEFAULT NULL COMMENT 'facebook, google … (display only)',
  `month` date NOT NULL COMMENT 'First day of a Dhaka calendar month',
  `amount` decimal(14,2) NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ad_spends_campaign_month_unique` (`campaign`,`month`),
  KEY `ad_spends_created_by_foreign` (`created_by`),
  KEY `ad_spends_updated_by_foreign` (`updated_by`),
  KEY `ad_spends_month_index` (`month`),
  CONSTRAINT `ad_spends_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ad_spends_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `addresses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned DEFAULT NULL,
  `label` varchar(64) DEFAULT NULL,
  `recipient_name` varchar(160) NOT NULL,
  `phone` varchar(16) NOT NULL COMMENT 'E.164',
  `alt_phone` varchar(16) DEFAULT NULL COMMENT 'E.164',
  `division_id` bigint unsigned NOT NULL,
  `district_id` bigint unsigned NOT NULL,
  `upazila_id` bigint unsigned DEFAULT NULL,
  `area` varchar(160) DEFAULT NULL,
  `address_line` varchar(500) NOT NULL,
  `landmark` varchar(255) DEFAULT NULL,
  `postcode` varchar(8) DEFAULT NULL,
  `type` varchar(16) NOT NULL DEFAULT 'home' COMMENT 'home|office|other',
  `is_default_shipping` tinyint(1) NOT NULL DEFAULT '0',
  `is_default_billing` tinyint(1) NOT NULL DEFAULT '0',
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `addresses_customer_id_foreign` (`customer_id`),
  KEY `addresses_division_id_foreign` (`division_id`),
  KEY `addresses_district_id_foreign` (`district_id`),
  KEY `addresses_upazila_id_foreign` (`upazila_id`),
  CONSTRAINT `addresses_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `addresses_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `addresses_division_id_foreign` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `addresses_upazila_id_foreign` FOREIGN KEY (`upazila_id`) REFERENCES `upazilas` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ai_brief_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ai_brief_actions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ai_brief_id` bigint unsigned NOT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `priority` varchar(10) NOT NULL COMMENT 'high|medium|low',
  `kind` varchar(20) NOT NULL COMMENT 'restock|campaign|verify_orders|bangla_copy|other',
  `title` varchar(160) NOT NULL,
  `why` varchar(600) NOT NULL,
  `figures` json NOT NULL,
  `target_type` varchar(30) NOT NULL,
  `target_id` bigint unsigned DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'open' COMMENT 'open|done|dismissed',
  `decided_by` bigint unsigned DEFAULT NULL,
  `decided_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ai_brief_actions_decided_by_foreign` (`decided_by`),
  KEY `ai_brief_actions_ai_brief_id_status_index` (`ai_brief_id`,`status`),
  KEY `ai_brief_actions_status_decided_at_index` (`status`,`decided_at`),
  CONSTRAINT `ai_brief_actions_ai_brief_id_foreign` FOREIGN KEY (`ai_brief_id`) REFERENCES `ai_briefs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ai_brief_actions_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ai_briefs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ai_briefs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `week_start` date NOT NULL COMMENT 'Monday of the Dhaka week the brief covers',
  `period_from` date NOT NULL,
  `period_to` date NOT NULL,
  `locale` varchar(5) NOT NULL,
  `provider` varchar(20) NOT NULL,
  `model` varchar(60) NOT NULL,
  `sentences` json NOT NULL,
  `generated_by` bigint unsigned DEFAULT NULL,
  `generated_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ai_briefs_week_start_unique` (`week_start`),
  KEY `ai_briefs_generated_by_foreign` (`generated_by`),
  CONSTRAINT `ai_briefs_generated_by_foreign` FOREIGN KEY (`generated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ai_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ai_requests` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `feature` varchar(30) NOT NULL,
  `provider` varchar(20) NOT NULL,
  `model` varchar(60) NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `status` varchar(20) NOT NULL,
  `reason` varchar(30) DEFAULT NULL,
  `input_tokens` int unsigned NOT NULL DEFAULT '0',
  `output_tokens` int unsigned NOT NULL DEFAULT '0',
  `cost_usd` decimal(12,6) NOT NULL DEFAULT '0.000000',
  `latency_ms` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ai_requests_user_id_foreign` (`user_id`),
  KEY `ai_requests_feature_created_at_index` (`feature`,`created_at`),
  KEY `ai_requests_created_at_index` (`created_at`),
  CONSTRAINT `ai_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `audit_sensitive`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_sensitive` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `action` varchar(64) NOT NULL,
  `model_type` varchar(255) DEFAULT NULL,
  `model_id` bigint unsigned DEFAULT NULL,
  `before` json DEFAULT NULL,
  `after` json DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `audit_sensitive_user_id_foreign` (`user_id`),
  KEY `audit_sensitive_model_type_model_id_index` (`model_type`,`model_id`),
  KEY `audit_sensitive_action_index` (`action`),
  KEY `audit_sensitive_created_at_index` (`created_at`),
  CONSTRAINT `audit_sensitive_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `automation_sends`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `automation_sends` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `automation` varchar(32) NOT NULL COMMENT 'review_request | birthday',
  `subject_id` bigint unsigned NOT NULL COMMENT 'orders.id or customers.id',
  `period` varchar(16) NOT NULL DEFAULT '',
  `customer_id` bigint unsigned DEFAULT NULL,
  `status` varchar(16) NOT NULL COMMENT 'queued | skipped',
  `skip_reason` varchar(32) DEFAULT NULL,
  `notification_log_id` bigint unsigned DEFAULT NULL,
  `coupon_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `automation_sends_once` (`automation`,`subject_id`,`period`),
  KEY `automation_sends_recent_idx` (`automation`,`created_at`),
  KEY `automation_sends_customer_id_foreign` (`customer_id`),
  KEY `automation_sends_coupon_id_foreign` (`coupon_id`),
  KEY `automation_sends_notification_log_id_foreign` (`notification_log_id`),
  CONSTRAINT `automation_sends_coupon_id_foreign` FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `automation_sends_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `automation_sends_notification_log_id_foreign` FOREIGN KEY (`notification_log_id`) REFERENCES `notification_logs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `banners`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `banners` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `placement` varchar(24) NOT NULL,
  `name` varchar(120) NOT NULL COMMENT 'Internal name, never shown to shoppers',
  `title` varchar(191) DEFAULT NULL,
  `title_bn` varchar(191) DEFAULT NULL,
  `body` varchar(500) DEFAULT NULL,
  `body_bn` varchar(500) DEFAULT NULL,
  `media_id` bigint unsigned DEFAULT NULL,
  `link_url` varchar(2048) DEFAULT NULL,
  `link_label` varchar(60) DEFAULT NULL,
  `link_label_bn` varchar(60) DEFAULT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `priority` smallint NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `starts_at` timestamp NULL DEFAULT NULL,
  `ends_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `banners_media_id_foreign` (`media_id`),
  KEY `banners_category_id_foreign` (`category_id`),
  KEY `banners_updated_by_foreign` (`updated_by`),
  KEY `banners_placement_is_active_priority_index` (`placement`,`is_active`,`priority`),
  CONSTRAINT `banners_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `banners_media_id_foreign` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `banners_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `barcode_sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `barcode_sequences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `prefix` varchar(3) NOT NULL,
  `next_number` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `barcode_sequences_prefix_unique` (`prefix`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `blog_authors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_authors` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `name_bn` varchar(120) DEFAULT NULL,
  `slug` varchar(94) NOT NULL,
  `bio` text,
  `bio_bn` text,
  `avatar_media_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `blog_authors_slug_unique` (`slug`),
  KEY `blog_authors_avatar_media_id_foreign` (`avatar_media_id`),
  KEY `blog_authors_user_id_foreign` (`user_id`),
  CONSTRAINT `blog_authors_avatar_media_id_foreign` FOREIGN KEY (`avatar_media_id`) REFERENCES `media` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `blog_authors_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `blog_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `name_bn` varchar(120) DEFAULT NULL,
  `slug` varchar(94) NOT NULL,
  `description` varchar(1000) DEFAULT NULL,
  `description_bn` varchar(1000) DEFAULT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `blog_categories_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `blog_post_products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_post_products` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `post_id` bigint unsigned NOT NULL,
  `section_id` bigint unsigned DEFAULT NULL,
  `product_id` bigint unsigned NOT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `note` varchar(500) DEFAULT NULL,
  `note_bn` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `blog_post_products_section_id_foreign` (`section_id`),
  KEY `blog_post_products_post_id_section_id_position_index` (`post_id`,`section_id`,`position`),
  KEY `blog_post_products_product_id_index` (`product_id`),
  CONSTRAINT `blog_post_products_post_id_foreign` FOREIGN KEY (`post_id`) REFERENCES `blog_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `blog_post_products_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `blog_post_products_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `blog_post_sections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `blog_post_sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_post_sections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `post_id` bigint unsigned NOT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `heading` varchar(191) NOT NULL,
  `heading_bn` varchar(191) DEFAULT NULL,
  `body` text,
  `body_bn` text,
  `age_band` varchar(16) DEFAULT NULL,
  `budget_min` decimal(14,2) DEFAULT NULL,
  `budget_max` decimal(14,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `blog_post_sections_post_id_position_index` (`post_id`,`position`),
  CONSTRAINT `blog_post_sections_post_id_foreign` FOREIGN KEY (`post_id`) REFERENCES `blog_posts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `blog_post_tag`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_post_tag` (
  `post_id` bigint unsigned NOT NULL,
  `tag_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`post_id`,`tag_id`),
  KEY `blog_post_tag_tag_id_index` (`tag_id`),
  CONSTRAINT `blog_post_tag_post_id_foreign` FOREIGN KEY (`post_id`) REFERENCES `blog_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `blog_post_tag_tag_id_foreign` FOREIGN KEY (`tag_id`) REFERENCES `blog_tags` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `blog_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_posts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(16) NOT NULL DEFAULT 'article',
  `slug` varchar(94) NOT NULL,
  `title` varchar(191) NOT NULL,
  `title_bn` varchar(191) DEFAULT NULL,
  `excerpt` varchar(500) DEFAULT NULL,
  `excerpt_bn` varchar(500) DEFAULT NULL,
  `body` longtext,
  `body_bn` longtext,
  `cover_media_id` bigint unsigned DEFAULT NULL,
  `author_id` bigint unsigned DEFAULT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `reading_minutes` smallint unsigned NOT NULL DEFAULT '1',
  `reading_minutes_bn` smallint unsigned DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'draft',
  `published_at` timestamp NULL DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `guide_age_band` varchar(16) DEFAULT NULL,
  `guide_budget_min` decimal(14,2) DEFAULT NULL,
  `guide_budget_max` decimal(14,2) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `blog_posts_slug_unique` (`slug`),
  KEY `blog_posts_cover_media_id_foreign` (`cover_media_id`),
  KEY `blog_posts_created_by_foreign` (`created_by`),
  KEY `blog_posts_updated_by_foreign` (`updated_by`),
  KEY `blog_posts_status_published_at_index` (`status`,`published_at`),
  KEY `blog_posts_type_status_published_at_index` (`type`,`status`,`published_at`),
  KEY `blog_posts_category_id_published_at_index` (`category_id`,`published_at`),
  KEY `blog_posts_author_id_published_at_index` (`author_id`,`published_at`),
  CONSTRAINT `blog_posts_author_id_foreign` FOREIGN KEY (`author_id`) REFERENCES `blog_authors` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `blog_posts_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `blog_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `blog_posts_cover_media_id_foreign` FOREIGN KEY (`cover_media_id`) REFERENCES `media` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `blog_posts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `blog_posts_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `blog_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_tags` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `name_bn` varchar(80) DEFAULT NULL,
  `slug` varchar(94) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `blog_tags_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `brands`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `brands` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `name_bn` varchar(120) DEFAULT NULL,
  `slug` varchar(94) NOT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `description` text,
  `description_bn` text,
  `country` char(2) DEFAULT NULL COMMENT 'ISO 3166-1 alpha-2 country of origin',
  `status` varchar(16) NOT NULL DEFAULT 'active',
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `brands_slug_unique` (`slug`),
  KEY `brands_status_name_index` (`status`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `capital_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `capital_entries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(16) NOT NULL COMMENT 'contribution|drawing',
  `holder_id` bigint unsigned NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `occurred_on` date NOT NULL COMMENT 'Dhaka calendar date',
  `method` varchar(20) NOT NULL COMMENT 'ExpensePaymentMethod value',
  `reference` varchar(120) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `reversal_of_id` bigint unsigned DEFAULT NULL,
  `recorded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `capital_entries_reversal_of_unique` (`reversal_of_id`),
  KEY `capital_entries_recorded_by_foreign` (`recorded_by`),
  KEY `capital_entries_holder_date_idx` (`holder_id`,`occurred_on`),
  KEY `capital_entries_date_idx` (`occurred_on`,`id`),
  CONSTRAINT `capital_entries_holder_id_foreign` FOREIGN KEY (`holder_id`) REFERENCES `capital_holders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `capital_entries_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `capital_entries_reversal_of_fk` FOREIGN KEY (`reversal_of_id`) REFERENCES `capital_entries` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `capital_holders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `capital_holders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `name_bn` varchar(120) DEFAULT NULL,
  `role` varchar(16) NOT NULL DEFAULT 'owner',
  `user_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `capital_holders_name_unique` (`name`),
  UNIQUE KEY `capital_holders_user_id_unique` (`user_id`),
  CONSTRAINT `capital_holders_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cart_follow_ups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cart_follow_ups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cart_id` bigint unsigned NOT NULL,
  `outcome` varchar(24) NOT NULL COMMENT 'FollowUpOutcome',
  `note` varchar(500) DEFAULT NULL,
  `callback_at` timestamp NULL DEFAULT NULL COMMENT 'UTC; only for call_back',
  `user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cart_follow_ups_user_id_foreign` (`user_id`),
  KEY `cart_follow_ups_cart_id_id_index` (`cart_id`,`id`),
  CONSTRAINT `cart_follow_ups_cart_id_foreign` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `cart_follow_ups_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cart_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cart_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cart_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  `unit_price` decimal(14,2) NOT NULL,
  `line_total` decimal(14,2) NOT NULL,
  `recommendation_source` varchar(32) DEFAULT NULL,
  `added_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cart_items_cart_id_variant_id_unique` (`cart_id`,`variant_id`),
  KEY `cart_items_variant_id_index` (`variant_id`),
  CONSTRAINT `cart_items_cart_id_foreign` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `cart_items_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cart_recoveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cart_recoveries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cart_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `phone_hash` varchar(64) DEFAULT NULL,
  `status` varchar(20) NOT NULL,
  `skip_reason` varchar(40) DEFAULT NULL,
  `locale` varchar(2) NOT NULL DEFAULT 'bn',
  `cart_value` decimal(14,2) NOT NULL DEFAULT '0.00',
  `item_count` int unsigned NOT NULL DEFAULT '0',
  `abandoned_at` timestamp NOT NULL,
  `restore_token_hash` varchar(64) DEFAULT NULL,
  `restore_expires_at` timestamp NULL DEFAULT NULL,
  `restored_at` timestamp NULL DEFAULT NULL,
  `recovered_order_id` bigint unsigned DEFAULT NULL,
  `recovered_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cart_recoveries_cart_id_unique` (`cart_id`),
  UNIQUE KEY `cart_recoveries_restore_token_hash_unique` (`restore_token_hash`),
  KEY `cart_recoveries_recovered_order_id_foreign` (`recovered_order_id`),
  KEY `cart_recoveries_phone_hash_created_at_index` (`phone_hash`,`created_at`),
  KEY `cart_recoveries_status_abandoned_at_index` (`status`,`abandoned_at`),
  KEY `cart_recoveries_customer_id_foreign` (`customer_id`),
  CONSTRAINT `cart_recoveries_cart_id_foreign` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `cart_recoveries_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cart_recoveries_recovered_order_id_foreign` FOREIGN KEY (`recovered_order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `carts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `carts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `token` char(36) NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `phone` varchar(16) DEFAULT NULL,
  `marketing_consent` tinyint(1) NOT NULL DEFAULT '0',
  `locale` varchar(2) DEFAULT NULL,
  `contact_captured_at` timestamp NULL DEFAULT NULL,
  `coupon_id` bigint unsigned DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'BDT',
  `subtotal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `discount_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `shipping_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `grand_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `item_count` int unsigned NOT NULL DEFAULT '0',
  `shipping_address_id` bigint unsigned DEFAULT NULL,
  `notes` text,
  `abandoned_at` timestamp NULL DEFAULT NULL,
  `recovery_email_sent_at` timestamp NULL DEFAULT NULL,
  `recovered_order_id` bigint unsigned DEFAULT NULL,
  `converted_at` timestamp NULL DEFAULT NULL,
  `order_id` bigint unsigned DEFAULT NULL,
  `merged_into_cart_id` bigint unsigned DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `carts_token_unique` (`token`),
  KEY `carts_coupon_id_foreign` (`coupon_id`),
  KEY `carts_customer_id_converted_at_index` (`customer_id`,`converted_at`),
  KEY `carts_expires_at_index` (`expires_at`),
  KEY `carts_converted_at_updated_at_index` (`converted_at`,`updated_at`),
  KEY `carts_order_id_foreign` (`order_id`),
  KEY `carts_recovered_order_id_foreign` (`recovered_order_id`),
  KEY `carts_shipping_address_id_foreign` (`shipping_address_id`),
  KEY `carts_merged_into_cart_id_foreign` (`merged_into_cart_id`),
  CONSTRAINT `carts_coupon_id_foreign` FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carts_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carts_merged_into_cart_id_foreign` FOREIGN KEY (`merged_into_cart_id`) REFERENCES `carts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carts_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `carts_recovered_order_id_foreign` FOREIGN KEY (`recovered_order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `carts_shipping_address_id_foreign` FOREIGN KEY (`shipping_address_id`) REFERENCES `addresses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint unsigned DEFAULT NULL,
  `_lft` int unsigned NOT NULL DEFAULT '0',
  `_rgt` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(120) NOT NULL,
  `name_bn` varchar(120) DEFAULT NULL,
  `slug` varchar(91) NOT NULL,
  `description` text,
  `description_bn` text,
  `tagline` varchar(60) DEFAULT NULL,
  `tagline_bn` varchar(60) DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `image_media_id` bigint unsigned DEFAULT NULL,
  `icon` varchar(64) DEFAULT NULL COMMENT 'Phosphor icon name, e.g. "puzzle-piece"',
  `banner_path` varchar(255) DEFAULT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `show_in_menu` tinyint(1) NOT NULL DEFAULT '1',
  `status` varchar(16) NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `categories_slug_unique` (`slug`),
  KEY `categories_parent_id_foreign` (`parent_id`),
  KEY `categories__lft__rgt_parent_id_index` (`_lft`,`_rgt`,`parent_id`),
  KEY `categories_status_show_in_menu_index` (`status`,`show_in_menu`),
  KEY `categories_image_media_id_foreign` (`image_media_id`),
  CONSTRAINT `categories_image_media_id_foreign` FOREIGN KEY (`image_media_id`) REFERENCES `media` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `categories_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `category_product`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `category_product` (
  `category_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`category_id`,`product_id`),
  KEY `category_product_product_id_index` (`product_id`),
  CONSTRAINT `category_product_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `category_product_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cms_block_media`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cms_block_media` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `media_id` bigint unsigned NOT NULL,
  `placement` varchar(32) NOT NULL,
  `layer` varchar(8) NOT NULL COMMENT 'draft | live',
  `block_uuid` char(36) NOT NULL,
  `block_type` varchar(32) NOT NULL,
  `block_label` varchar(191) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cms_block_media_unique` (`media_id`,`placement`,`layer`,`block_uuid`),
  KEY `cms_block_media_placement_layer` (`placement`,`layer`),
  CONSTRAINT `cms_block_media_media_id_foreign` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cms_blocks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cms_blocks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` char(36) NOT NULL,
  `placement` varchar(24) NOT NULL DEFAULT 'home' COMMENT 'BlockPlacement',
  `type` varchar(32) NOT NULL COMMENT 'BlockType',
  `label` varchar(120) DEFAULT NULL COMMENT 'Internal name in the builder, never shown to shoppers',
  `content` json NOT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `show_en` tinyint(1) NOT NULL DEFAULT '1',
  `show_bn` tinyint(1) NOT NULL DEFAULT '1',
  `show_mobile` tinyint(1) NOT NULL DEFAULT '1',
  `show_desktop` tinyint(1) NOT NULL DEFAULT '1',
  `starts_at` timestamp NULL DEFAULT NULL,
  `ends_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cms_blocks_uuid_unique` (`uuid`),
  KEY `cms_blocks_created_by_foreign` (`created_by`),
  KEY `cms_blocks_updated_by_foreign` (`updated_by`),
  KEY `cms_blocks_placement_position_index` (`placement`,`position`),
  CONSTRAINT `cms_blocks_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cms_blocks_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cms_layout_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cms_layout_versions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `placement` varchar(24) NOT NULL DEFAULT 'home' COMMENT 'BlockPlacement',
  `version` int unsigned NOT NULL,
  `blocks` json NOT NULL,
  `block_count` smallint unsigned NOT NULL DEFAULT '0',
  `content_hash` char(64) NOT NULL,
  `restored_from_version` int unsigned DEFAULT NULL,
  `note` varchar(191) DEFAULT NULL,
  `published_by` bigint unsigned DEFAULT NULL,
  `published_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cms_layout_versions_placement_version_unique` (`placement`,`version`),
  KEY `cms_layout_versions_published_by_foreign` (`published_by`),
  CONSTRAINT `cms_layout_versions_published_by_foreign` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cms_pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cms_pages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(94) NOT NULL,
  `title` varchar(191) NOT NULL,
  `title_bn` varchar(191) DEFAULT NULL,
  `content` longtext,
  `content_bn` longtext,
  `faq_items` json DEFAULT NULL,
  `template` varchar(16) NOT NULL DEFAULT 'default' COMMENT 'default|sidebar|faq',
  `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft|published|archived',
  `published_at` timestamp NULL DEFAULT NULL,
  `author_id` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cms_pages_slug_unique` (`slug`),
  KEY `cms_pages_author_id_foreign` (`author_id`),
  KEY `cms_pages_updated_by_foreign` (`updated_by`),
  KEY `cms_pages_status_published_at_index` (`status`,`published_at`),
  CONSTRAINT `cms_pages_author_id_foreign` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cms_pages_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `coupon_usages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `coupon_usages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `coupon_id` bigint unsigned NOT NULL,
  `order_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `phone` varchar(16) NOT NULL,
  `discount_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `used_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `coupon_usages_coupon_id_order_id_unique` (`coupon_id`,`order_id`),
  KEY `coupon_usages_coupon_id_phone_index` (`coupon_id`,`phone`),
  KEY `coupon_usages_coupon_id_customer_id_index` (`coupon_id`,`customer_id`),
  KEY `coupon_usages_order_id_index` (`order_id`),
  KEY `coupon_usages_customer_id_foreign` (`customer_id`),
  CONSTRAINT `coupon_usages_coupon_id_foreign` FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `coupon_usages_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `coupon_usages_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `coupons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `coupons` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `batch` varchar(40) DEFAULT NULL,
  `type` varchar(20) NOT NULL,
  `value` decimal(14,2) NOT NULL DEFAULT '0.00',
  `max_discount` decimal(14,2) DEFAULT NULL,
  `min_order_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `usage_limit_total` int unsigned DEFAULT NULL,
  `usage_limit_per_customer` int unsigned DEFAULT NULL,
  `used_count` int unsigned NOT NULL DEFAULT '0',
  `starts_at` timestamp NULL DEFAULT NULL,
  `ends_at` timestamp NULL DEFAULT NULL,
  `applies_to` varchar(20) NOT NULL DEFAULT 'all',
  `conditions` json DEFAULT NULL,
  `excludes` json DEFAULT NULL,
  `first_order_only` tinyint(1) NOT NULL DEFAULT '0',
  `customer_segment_id` bigint unsigned DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `coupons_code_unique` (`code`),
  KEY `coupons_created_by_foreign` (`created_by`),
  KEY `coupons_is_active_ends_at_index` (`is_active`,`ends_at`),
  KEY `coupons_batch_index` (`batch`),
  KEY `coupons_customer_id_foreign` (`customer_id`),
  CONSTRAINT `coupons_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `coupons_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `courier_fraud_lookups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `courier_fraud_lookups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `provider_id` bigint unsigned NOT NULL,
  `phone` varchar(20) NOT NULL COMMENT 'E.164',
  `total_parcels` int unsigned DEFAULT NULL,
  `total_delivered` int unsigned DEFAULT NULL,
  `total_cancelled` int unsigned DEFAULT NULL,
  `total_fraud_reports` int unsigned DEFAULT NULL,
  `delivery_ratio` decimal(5,4) DEFAULT NULL,
  `cancellation_ratio` decimal(5,4) DEFAULT NULL,
  `raw` json DEFAULT NULL,
  `source` varchar(32) NOT NULL DEFAULT 'official_api',
  `fetched_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `courier_fraud_lookups_phone_fetched_at_index` (`phone`,`fetched_at`),
  KEY `courier_fraud_lookups_provider_id_phone_fetched_at_index` (`provider_id`,`phone`,`fetched_at`),
  CONSTRAINT `courier_fraud_lookups_provider_id_foreign` FOREIGN KEY (`provider_id`) REFERENCES `courier_providers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `courier_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `courier_locations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `provider_id` bigint unsigned NOT NULL,
  `external_key` varchar(64) NOT NULL COMMENT '{city}:{zone}:{area|-} — the upsert key',
  `external_city_id` varchar(32) NOT NULL,
  `external_city_name` varchar(120) NOT NULL,
  `external_zone_id` varchar(32) NOT NULL,
  `external_zone_name` varchar(160) NOT NULL,
  `external_area_id` varchar(32) DEFAULT NULL COMMENT 'NULL = a zone-level row',
  `external_area_name` varchar(160) DEFAULT NULL,
  `home_delivery_available` tinyint(1) DEFAULT NULL,
  `pickup_available` tinyint(1) DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `upazila_id` bigint unsigned DEFAULT NULL,
  `is_mapped` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'set only by a human (rule 32)',
  `mapped_by` bigint unsigned DEFAULT NULL,
  `mapped_at` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'false once the provider stops returning it',
  `synced_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `courier_locations_provider_id_external_key_unique` (`provider_id`,`external_key`),
  KEY `courier_locations_district_id_foreign` (`district_id`),
  KEY `courier_locations_upazila_id_foreign` (`upazila_id`),
  KEY `courier_locations_mapped_by_foreign` (`mapped_by`),
  KEY `courier_locations_provider_id_is_mapped_index` (`provider_id`,`is_mapped`),
  KEY `courier_locations_provider_id_district_id_upazila_id_index` (`provider_id`,`district_id`,`upazila_id`),
  KEY `courier_locations_provider_id_external_city_id_index` (`provider_id`,`external_city_id`),
  KEY `courier_locations_provider_id_external_zone_id_index` (`provider_id`,`external_zone_id`),
  CONSTRAINT `courier_locations_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `courier_locations_mapped_by_foreign` FOREIGN KEY (`mapped_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `courier_locations_provider_id_foreign` FOREIGN KEY (`provider_id`) REFERENCES `courier_providers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `courier_locations_upazila_id_foreign` FOREIGN KEY (`upazila_id`) REFERENCES `upazilas` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `courier_providers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `courier_providers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) NOT NULL COMMENT 'pathao|steadfast|…',
  `name` varchar(80) NOT NULL,
  `name_bn` varchar(120) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `verified` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'rule 33a: no production booking while false',
  `requires_location_mapping` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Pathao true, Steadfast false (§3.6)',
  `credentials` text COMMENT 'encrypted JSON (rule 20)',
  `credentials_updated_at` timestamp NULL DEFAULT NULL,
  `settings` json DEFAULT NULL,
  `supports_bulk` tinyint(1) NOT NULL DEFAULT '0',
  `supports_webhook` tinyint(1) NOT NULL DEFAULT '0',
  `webhook_secret` text COMMENT 'encrypted',
  `base_charge_dhaka` decimal(14,2) NOT NULL DEFAULT '0.00',
  `base_charge_suburb` decimal(14,2) NOT NULL DEFAULT '0.00',
  `base_charge_outside` decimal(14,2) NOT NULL DEFAULT '0.00',
  `included_weight_grams` int unsigned NOT NULL DEFAULT '1000',
  `per_kg_charge` decimal(14,2) NOT NULL DEFAULT '0.00',
  `cod_fee_percent` decimal(5,2) NOT NULL DEFAULT '0.00',
  `return_charge` decimal(14,2) NOT NULL DEFAULT '0.00',
  `rate_card_updated_at` timestamp NULL DEFAULT NULL,
  `balance` decimal(14,2) DEFAULT NULL,
  `balance_checked_at` timestamp NULL DEFAULT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `courier_providers_code_unique` (`code`),
  KEY `courier_providers_is_active_is_default_index` (`is_active`,`is_default`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `courier_settlement_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `courier_settlement_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `settlement_id` bigint unsigned NOT NULL,
  `line_no` int unsigned DEFAULT NULL COMMENT 'Row in the statement; null for a missing line',
  `consignment_id` varchar(64) DEFAULT NULL,
  `shipment_id` bigint unsigned DEFAULT NULL,
  `order_id` bigint unsigned DEFAULT NULL,
  `cod_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `charges` decimal(14,2) NOT NULL DEFAULT '0.00',
  `cod_fee` decimal(14,2) NOT NULL DEFAULT '0.00',
  `return_charge` decimal(14,2) NOT NULL DEFAULT '0.00',
  `net` decimal(14,2) NOT NULL DEFAULT '0.00',
  `expected_cod` decimal(14,2) DEFAULT NULL,
  `expected_net` decimal(14,2) DEFAULT NULL,
  `variance` decimal(14,2) NOT NULL DEFAULT '0.00',
  `variance_type` varchar(24) NOT NULL DEFAULT 'none',
  `is_matched` tinyint(1) NOT NULL DEFAULT '0',
  `review_status` varchar(12) NOT NULL DEFAULT 'pending' COMMENT 'pending|accepted|excluded',
  `review_note` varchar(500) DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `booked_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `courier_settlement_items_reviewed_by_foreign` (`reviewed_by`),
  KEY `courier_settlement_items_settlement_id_variance_type_index` (`settlement_id`,`variance_type`),
  KEY `courier_settlement_items_shipment_id_index` (`shipment_id`),
  KEY `courier_settlement_items_consignment_id_index` (`consignment_id`),
  KEY `courier_settlement_items_order_id_index` (`order_id`),
  CONSTRAINT `courier_settlement_items_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `courier_settlement_items_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `courier_settlement_items_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `courier_settlements` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `courier_settlement_items_shipment_id_foreign` FOREIGN KEY (`shipment_id`) REFERENCES `shipments` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `courier_settlements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `courier_settlements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `provider_id` bigint unsigned NOT NULL,
  `reference` varchar(120) NOT NULL COMMENT 'The courier''s payment id / statement number',
  `period_start` date DEFAULT NULL,
  `period_end` date DEFAULT NULL,
  `cod_collected` decimal(14,2) NOT NULL DEFAULT '0.00',
  `delivery_charges` decimal(14,2) NOT NULL DEFAULT '0.00',
  `cod_fees` decimal(14,2) NOT NULL DEFAULT '0.00',
  `return_charges` decimal(14,2) NOT NULL DEFAULT '0.00',
  `adjustments` decimal(14,2) NOT NULL DEFAULT '0.00',
  `net_received` decimal(14,2) NOT NULL DEFAULT '0.00',
  `received_at` date NOT NULL COMMENT 'Dhaka date the money arrived',
  `status` varchar(16) NOT NULL DEFAULT 'received' COMMENT 'SettlementStatus',
  `source` varchar(8) NOT NULL COMMENT 'csv|xlsx|manual',
  `variance_count` int unsigned NOT NULL DEFAULT '0',
  `statement_path` varchar(255) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `imported_by` bigint unsigned DEFAULT NULL,
  `confirmed_by` bigint unsigned DEFAULT NULL,
  `confirmed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `courier_settlements_provider_id_reference_unique` (`provider_id`,`reference`),
  KEY `courier_settlements_imported_by_foreign` (`imported_by`),
  KEY `courier_settlements_confirmed_by_foreign` (`confirmed_by`),
  KEY `courier_settlements_status_received_at_index` (`status`,`received_at`),
  CONSTRAINT `courier_settlements_confirmed_by_foreign` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `courier_settlements_imported_by_foreign` FOREIGN KEY (`imported_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `courier_settlements_provider_id_foreign` FOREIGN KEY (`provider_id`) REFERENCES `courier_providers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `courier_tracking_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `courier_tracking_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `shipment_id` bigint unsigned NOT NULL,
  `provider_id` bigint unsigned NOT NULL,
  `normalised_status` varchar(24) NOT NULL,
  `from_status` varchar(24) DEFAULT NULL,
  `provider_status` varchar(64) DEFAULT NULL,
  `message` varchar(255) DEFAULT NULL,
  `location` varchar(191) DEFAULT NULL,
  `occurred_at` timestamp NOT NULL,
  `received_at` timestamp NOT NULL,
  `payload` json DEFAULT NULL,
  `source` varchar(16) NOT NULL COMMENT 'webhook|poll|manual|booking',
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `courier_tracking_events_idempotent` (`shipment_id`,`normalised_status`,`occurred_at`),
  KEY `courier_tracking_events_provider_id_foreign` (`provider_id`),
  KEY `courier_tracking_events_shipment_id_occurred_at_index` (`shipment_id`,`occurred_at`),
  CONSTRAINT `courier_tracking_events_provider_id_foreign` FOREIGN KEY (`provider_id`) REFERENCES `courier_providers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `courier_tracking_events_shipment_id_foreign` FOREIGN KEY (`shipment_id`) REFERENCES `shipments` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `credit_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `credit_notes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `series` varchar(8) NOT NULL,
  `year` smallint unsigned NOT NULL,
  `sequence` int unsigned NOT NULL,
  `number` varchar(32) NOT NULL,
  `invoice_id` bigint unsigned NOT NULL,
  `order_id` bigint unsigned NOT NULL,
  `invoice_number` varchar(32) NOT NULL,
  `invoice_issued_at` timestamp NOT NULL,
  `reason` varchar(32) NOT NULL COMMENT 'order_cancelled | refund',
  `source_type` varchar(32) NOT NULL COMMENT 'order_cancellation | refund',
  `source_id` bigint unsigned NOT NULL,
  `source_reference` varchar(64) DEFAULT NULL COMMENT 'order number, or refund + RMA number',
  `note` varchar(500) DEFAULT NULL,
  `issued_to` json NOT NULL,
  `issued_by` json NOT NULL,
  `lines` json NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'BDT',
  `subtotal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `shipping` decimal(14,2) NOT NULL DEFAULT '0.00',
  `tax` decimal(14,2) NOT NULL DEFAULT '0.00',
  `adjustment` decimal(14,2) NOT NULL DEFAULT '0.00',
  `total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `amount_in_words` varchar(255) DEFAULT NULL,
  `issued_at` timestamp NOT NULL,
  `template` varchar(32) NOT NULL DEFAULT 'standard',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `amount_in_words_bn` varchar(400) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `credit_notes_series_seq_unique` (`series`,`year`,`sequence`),
  UNIQUE KEY `credit_notes_source_unique` (`source_type`,`source_id`),
  UNIQUE KEY `credit_notes_number_unique` (`number`),
  KEY `credit_notes_invoice_id_foreign` (`invoice_id`),
  KEY `credit_notes_order_id_foreign` (`order_id`),
  KEY `credit_notes_created_by_foreign` (`created_by`),
  KEY `credit_notes_issued_idx` (`issued_at`),
  CONSTRAINT `credit_notes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `credit_notes_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `credit_notes_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customer_children`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_children` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `name` varchar(40) DEFAULT NULL COMMENT 'first name or nickname, optional',
  `birth_month` tinyint unsigned NOT NULL,
  `birth_day` tinyint unsigned NOT NULL,
  `birth_year` smallint unsigned DEFAULT NULL COMMENT 'optional: only to show an age',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_children_customer_id_foreign` (`customer_id`),
  KEY `customer_children_birthday_idx` (`birth_month`,`birth_day`),
  CONSTRAINT `customer_children_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customer_message_consents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_message_consents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `purpose` varchar(32) NOT NULL COMMENT 'birthday',
  `consented` tinyint(1) NOT NULL DEFAULT '0',
  `consented_at` timestamp NULL DEFAULT NULL,
  `withdrawn_at` timestamp NULL DEFAULT NULL,
  `source` varchar(16) NOT NULL COMMENT 'admin | storefront',
  `recorded_by` bigint unsigned DEFAULT NULL,
  `confirmation_method` varchar(16) DEFAULT NULL,
  `confirmation_note` varchar(200) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_message_consents_unique` (`customer_id`,`purpose`),
  KEY `customer_message_consents_recorded_by_foreign` (`recorded_by`),
  KEY `customer_message_consents_purpose_idx` (`purpose`,`consented`),
  CONSTRAINT `customer_message_consents_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_message_consents_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customer_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_notes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `body` text NOT NULL,
  `is_pinned` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_notes_user_id_foreign` (`user_id`),
  KEY `customer_notes_customer_created_idx` (`customer_id`,`created_at`),
  CONSTRAINT `customer_notes_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `customer_notes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customer_otps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_otps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `phone_hash` char(64) NOT NULL,
  `code_hash` char(64) NOT NULL,
  `purpose` varchar(16) NOT NULL DEFAULT 'login',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `expires_at` timestamp NOT NULL,
  `consumed_at` timestamp NULL DEFAULT NULL,
  `ip_hash` char(64) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_otps_phone_hash_created_at_index` (`phone_hash`,`created_at`),
  KEY `customer_otps_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customer_risk_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_risk_profiles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `phone` varchar(16) NOT NULL COMMENT 'E.164',
  `customer_id` bigint unsigned DEFAULT NULL,
  `total_orders` int unsigned NOT NULL DEFAULT '0',
  `delivered_count` int unsigned NOT NULL DEFAULT '0',
  `cancelled_count` int unsigned NOT NULL DEFAULT '0',
  `returned_count` int unsigned NOT NULL DEFAULT '0',
  `failed_delivery_count` int unsigned NOT NULL DEFAULT '0',
  `refused_count` int unsigned NOT NULL DEFAULT '0',
  `internal_score` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0–100, ours',
  `score_breakdown` json DEFAULT NULL,
  `score_computed_at` timestamp NULL DEFAULT NULL,
  `courier_data` json DEFAULT NULL,
  `courier_checked_at` timestamp NULL DEFAULT NULL,
  `courier_delivered_count` int unsigned DEFAULT NULL,
  `courier_cancelled_count` int unsigned DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'normal' COMMENT 'RiskProfileStatus',
  `status_reason` varchar(500) DEFAULT NULL,
  `status_set_by` bigint unsigned DEFAULT NULL,
  `status_set_at` timestamp NULL DEFAULT NULL,
  `manual_note` varchar(1000) DEFAULT NULL,
  `last_order_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_risk_profiles_phone_unique` (`phone`),
  KEY `customer_risk_profiles_customer_id_foreign` (`customer_id`),
  KEY `customer_risk_profiles_status_set_by_foreign` (`status_set_by`),
  KEY `customer_risk_profiles_status_index` (`status`),
  KEY `customer_risk_profiles_internal_score_index` (`internal_score`),
  CONSTRAINT `customer_risk_profiles_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_risk_profiles_status_set_by_foreign` FOREIGN KEY (`status_set_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `name` varchar(160) NOT NULL,
  `phone` varchar(16) NOT NULL COMMENT 'E.164',
  `phone_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `password_set_at` timestamp NULL DEFAULT NULL,
  `email` varchar(191) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` varchar(16) DEFAULT NULL,
  `preferred_language` varchar(2) NOT NULL DEFAULT 'bn' COMMENT 'bn|en',
  `source` varchar(16) NOT NULL DEFAULT 'web' COMMENT 'CustomerSource',
  `tags` json DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'active' COMMENT 'CustomerStatus',
  `first_order_at` timestamp NULL DEFAULT NULL,
  `last_order_at` timestamp NULL DEFAULT NULL,
  `orders_count` int unsigned NOT NULL DEFAULT '0',
  `delivered_orders_count` int unsigned NOT NULL DEFAULT '0',
  `total_spent` decimal(14,2) NOT NULL DEFAULT '0.00',
  `avg_order_value` decimal(14,2) NOT NULL DEFAULT '0.00',
  `aggregates_refreshed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customers_phone_unique` (`phone`),
  KEY `customers_total_spent_index` (`total_spent`),
  KEY `customers_last_order_at_index` (`last_order_at`),
  KEY `customers_orders_count_index` (`orders_count`),
  KEY `customers_user_id_index` (`user_id`),
  KEY `customers_created_at_index` (`created_at`),
  CONSTRAINT `customers_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_financial_summaries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `daily_financial_summaries` (
  `summary_date` date NOT NULL COMMENT 'Dhaka calendar date',
  `sale_revenue` decimal(14,2) NOT NULL DEFAULT '0.00',
  `cogs` decimal(14,2) NOT NULL DEFAULT '0.00',
  `discount_given` decimal(14,2) NOT NULL DEFAULT '0.00',
  `shipping_revenue` decimal(14,2) NOT NULL DEFAULT '0.00',
  `courier_charge` decimal(14,2) NOT NULL DEFAULT '0.00',
  `courier_cod_fee` decimal(14,2) NOT NULL DEFAULT '0.00',
  `courier_return_charge` decimal(14,2) NOT NULL DEFAULT '0.00',
  `gateway_fee` decimal(14,2) NOT NULL DEFAULT '0.00',
  `packaging` decimal(14,2) NOT NULL DEFAULT '0.00',
  `marketing` decimal(14,2) NOT NULL DEFAULT '0.00',
  `salary` decimal(14,2) NOT NULL DEFAULT '0.00',
  `rent` decimal(14,2) NOT NULL DEFAULT '0.00',
  `utility` decimal(14,2) NOT NULL DEFAULT '0.00',
  `refund` decimal(14,2) NOT NULL DEFAULT '0.00',
  `inventory_write_off` decimal(14,2) NOT NULL DEFAULT '0.00',
  `supplier_payment` decimal(14,2) NOT NULL DEFAULT '0.00',
  `cod_received` decimal(14,2) NOT NULL DEFAULT '0.00',
  `other_income` decimal(14,2) NOT NULL DEFAULT '0.00',
  `other_expense` decimal(14,2) NOT NULL DEFAULT '0.00',
  `recognised_in` decimal(14,2) NOT NULL DEFAULT '0.00',
  `recognised_out` decimal(14,2) NOT NULL DEFAULT '0.00',
  `net_profit` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'recognised_in − recognised_out',
  `cash_in` decimal(14,2) NOT NULL DEFAULT '0.00',
  `cash_out` decimal(14,2) NOT NULL DEFAULT '0.00',
  `net_cash` decimal(14,2) NOT NULL DEFAULT '0.00',
  `orders_placed` int unsigned NOT NULL DEFAULT '0',
  `orders_delivered` int unsigned NOT NULL DEFAULT '0',
  `orders_cancelled` int unsigned NOT NULL DEFAULT '0',
  `orders_returned` int unsigned NOT NULL DEFAULT '0',
  `new_customers` int unsigned NOT NULL DEFAULT '0',
  `units_sold` int unsigned NOT NULL DEFAULT '0',
  `cod_receivable_closing` decimal(14,2) NOT NULL DEFAULT '0.00',
  `computed_at` timestamp NULL DEFAULT NULL,
  `owner_capital_in` decimal(14,2) NOT NULL DEFAULT '0.00',
  `owner_drawing` decimal(14,2) NOT NULL DEFAULT '0.00',
  `pos_receipt` decimal(14,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`summary_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `districts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `districts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `division_id` bigint unsigned NOT NULL,
  `name` varchar(64) NOT NULL,
  `name_bn` varchar(128) NOT NULL,
  `pcode` varchar(16) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `districts_division_id_name_unique` (`division_id`,`name`),
  UNIQUE KEY `districts_pcode_unique` (`pcode`),
  CONSTRAINT `districts_division_id_foreign` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `divisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `divisions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(64) NOT NULL,
  `name_bn` varchar(128) NOT NULL,
  `pcode` varchar(16) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `divisions_name_unique` (`name`),
  UNIQUE KEY `divisions_pcode_unique` (`pcode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `expense_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `expense_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `name_bn` varchar(120) DEFAULT NULL,
  `type` varchar(16) NOT NULL COMMENT 'ExpenseCategoryType',
  `ledger_type` varchar(32) DEFAULT NULL COMMENT 'LedgerEntryType for its expenses; null = derived from type',
  `is_fixed` tinyint(1) NOT NULL DEFAULT '0',
  `capitalised` tinyint(1) NOT NULL DEFAULT '0',
  `parent_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `expense_categories_parent_id_name_unique` (`parent_id`,`name`),
  CONSTRAINT `expense_categories_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `expense_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `expenses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `category_id` bigint unsigned NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `expense_date` date NOT NULL COMMENT 'Dhaka calendar date',
  `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'ExpenseStatus',
  `payment_method` varchar(24) DEFAULT NULL COMMENT 'ExpensePaymentMethod; null = unpaid',
  `paid_on` date DEFAULT NULL,
  `reference` varchar(120) DEFAULT NULL,
  `vendor` varchar(160) DEFAULT NULL,
  `description` varchar(1000) DEFAULT NULL,
  `attachment_path` varchar(500) DEFAULT NULL,
  `attachment_name` varchar(191) DEFAULT NULL,
  `attachment_mime` varchar(64) DEFAULT NULL,
  `attachment_size` int unsigned DEFAULT NULL,
  `is_recurring` tinyint(1) NOT NULL DEFAULT '0',
  `recurrence` varchar(16) DEFAULT NULL COMMENT 'ExpenseRecurrence',
  `recurrence_parent_id` bigint unsigned DEFAULT NULL,
  `recurrence_period` char(7) DEFAULT NULL COMMENT 'Y-m of a generated copy',
  `order_id` bigint unsigned DEFAULT NULL,
  `shipment_id` bigint unsigned DEFAULT NULL,
  `purchase_receipt_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejected_reason` varchar(500) DEFAULT NULL,
  `voided_by` bigint unsigned DEFAULT NULL,
  `voided_at` timestamp NULL DEFAULT NULL,
  `void_reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `expenses_recurrence_parent_id_recurrence_period_unique` (`recurrence_parent_id`,`recurrence_period`),
  UNIQUE KEY `expenses_purchase_receipt_id_unique` (`purchase_receipt_id`),
  KEY `expenses_category_id_foreign` (`category_id`),
  KEY `expenses_created_by_foreign` (`created_by`),
  KEY `expenses_approved_by_foreign` (`approved_by`),
  KEY `expenses_voided_by_foreign` (`voided_by`),
  KEY `expenses_expense_date_category_id_index` (`expense_date`,`category_id`),
  KEY `expenses_status_expense_date_index` (`status`,`expense_date`),
  KEY `expenses_order_id_index` (`order_id`),
  KEY `expenses_shipment_id_foreign` (`shipment_id`),
  CONSTRAINT `expenses_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `expenses_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `expenses_purchase_receipt_id_foreign` FOREIGN KEY (`purchase_receipt_id`) REFERENCES `purchase_receipts` (`id`),
  CONSTRAINT `expenses_recurrence_parent_id_foreign` FOREIGN KEY (`recurrence_parent_id`) REFERENCES `expenses` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `expenses_shipment_id_foreign` FOREIGN KEY (`shipment_id`) REFERENCES `shipments` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `expenses_voided_by_foreign` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` varchar(255) NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `financial_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `financial_transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(32) NOT NULL COMMENT 'LedgerEntryType',
  `direction` varchar(3) NOT NULL COMMENT 'Direction: in|out',
  `amount` decimal(14,2) NOT NULL,
  `occurred_on` date NOT NULL COMMENT 'Dhaka calendar date',
  `source_type` varchar(48) NOT NULL,
  `source_id` bigint unsigned NOT NULL,
  `order_id` bigint unsigned DEFAULT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `is_cash_movement` tinyint(1) NOT NULL DEFAULT '0',
  `is_recognised_revenue` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `financial_transactions_source_type_unique` (`source_type`,`source_id`,`type`),
  KEY `financial_transactions_category_id_foreign` (`category_id`),
  KEY `financial_transactions_type_occurred_on_index` (`type`,`occurred_on`),
  KEY `ft_report_cover_idx` (`occurred_on`,`is_recognised_revenue`,`is_cash_movement`,`type`,`direction`,`amount`),
  KEY `financial_transactions_order_id_type_index` (`order_id`,`type`),
  CONSTRAINT `financial_transactions_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `financial_transactions_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `flash_sale_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `flash_sale_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `promotion_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `sale_price` decimal(14,2) NOT NULL,
  `allotment` int unsigned NOT NULL,
  `claimed` int unsigned NOT NULL DEFAULT '0',
  `per_order_limit` smallint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `flash_sale_items_promotion_id_variant_id_unique` (`promotion_id`,`variant_id`),
  KEY `flash_sale_items_variant_id_index` (`variant_id`),
  CONSTRAINT `flash_sale_items_promotion_id_foreign` FOREIGN KEY (`promotion_id`) REFERENCES `promotions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `flash_sale_items_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fraud_check_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fraud_check_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) NOT NULL COMMENT 'bdcourier',
  `credentials` text COMMENT 'encrypted:array — api_key, base_url',
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fraud_check_accounts_code_unique` (`code`),
  KEY `fraud_check_accounts_updated_by_foreign` (`updated_by`),
  CONSTRAINT `fraud_check_accounts_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fraud_check_lookups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fraud_check_lookups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(30) NOT NULL COMMENT 'bdcourier',
  `phone` varchar(20) NOT NULL COMMENT 'E.164',
  `total_parcels` int unsigned NOT NULL COMMENT 'counted couriers only',
  `total_delivered` int unsigned NOT NULL,
  `total_returned` int unsigned NOT NULL,
  `couriers` json NOT NULL COMMENT 'per-courier rows as parsed',
  `reports` json DEFAULT NULL COMMENT 'other merchants'' reports, no names',
  `fetched_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fraud_check_lookups_source_phone_fetched_at_index` (`source`,`phone`,`fetched_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `guest_wishlist_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `guest_wishlist_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `guest_wishlist_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `guest_wishlist_items_guest_wishlist_id_product_id_unique` (`guest_wishlist_id`,`product_id`),
  KEY `guest_wishlist_items_product_id_index` (`product_id`),
  CONSTRAINT `guest_wishlist_items_guest_wishlist_id_foreign` FOREIGN KEY (`guest_wishlist_id`) REFERENCES `guest_wishlists` (`id`) ON DELETE CASCADE,
  CONSTRAINT `guest_wishlist_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `guest_wishlists`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `guest_wishlists` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `token_hash` char(64) NOT NULL,
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `guest_wishlists_token_hash_unique` (`token_hash`),
  KEY `guest_wishlists_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_broadcast_recipients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_broadcast_recipients` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `broadcast_id` bigint unsigned NOT NULL,
  `conversation_id` bigint unsigned NOT NULL,
  `status` varchar(8) NOT NULL DEFAULT 'queued' COMMENT 'queued | sent | skipped | failed',
  `skip_reason` varchar(24) DEFAULT NULL,
  `message_ids` json DEFAULT NULL,
  `written_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `replied_at` datetime DEFAULT NULL,
  `ordered_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_broadcast_recipients_broadcast_id_conversation_id_unique` (`broadcast_id`,`conversation_id`),
  KEY `inbox_broadcast_recipients_conversation_id_written_at_index` (`conversation_id`,`written_at`),
  KEY `inbox_broadcast_recipients_status_sent_at_index` (`status`,`sent_at`),
  CONSTRAINT `inbox_broadcast_recipients_broadcast_id_foreign` FOREIGN KEY (`broadcast_id`) REFERENCES `inbox_broadcasts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inbox_broadcast_recipients_conversation_id_foreign` FOREIGN KEY (`conversation_id`) REFERENCES `inbox_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_broadcasts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_broadcasts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL COMMENT 'staff only, never sent',
  `status` varchar(12) NOT NULL DEFAULT 'draft' COMMENT 'draft | scheduled | sending | sent | cancelled',
  `audience` json NOT NULL,
  `saved_reply_id` bigint unsigned DEFAULT NULL,
  `offer_note` text,
  `offer_valid_until` datetime DEFAULT NULL,
  `tested_at` datetime DEFAULT NULL,
  `tested_by` bigint unsigned DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancelled_by` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inbox_broadcasts_saved_reply_id_foreign` (`saved_reply_id`),
  KEY `inbox_broadcasts_tested_by_foreign` (`tested_by`),
  KEY `inbox_broadcasts_cancelled_by_foreign` (`cancelled_by`),
  KEY `inbox_broadcasts_created_by_foreign` (`created_by`),
  KEY `inbox_broadcasts_updated_by_foreign` (`updated_by`),
  KEY `inbox_broadcasts_status_scheduled_at_index` (`status`,`scheduled_at`),
  CONSTRAINT `inbox_broadcasts_cancelled_by_foreign` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_broadcasts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_broadcasts_saved_reply_id_foreign` FOREIGN KEY (`saved_reply_id`) REFERENCES `saved_replies` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_broadcasts_tested_by_foreign` FOREIGN KEY (`tested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_broadcasts_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_comments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `external_id` varchar(191) NOT NULL COMMENT 'Graph comment id',
  `post_id` bigint unsigned NOT NULL,
  `parent_external_id` varchar(191) DEFAULT NULL COMMENT 'the comment replied to; null under the post',
  `commenter_id` varchar(191) DEFAULT NULL COMMENT 'page-scoped id of the person',
  `commenter_name` varchar(191) DEFAULT NULL,
  `message` text,
  `commented_at` datetime NOT NULL,
  `kind` varchar(12) NOT NULL DEFAULT 'other' COMMENT 'question | praise | complaint | junk | other',
  `status` varchar(12) NOT NULL DEFAULT 'to_check' COMMENT 'to_check | answered | needs_you | hidden | deleted | done',
  `action` varchar(16) DEFAULT NULL COMMENT 'what the free rules decided',
  `saved_reply_id` bigint unsigned DEFAULT NULL,
  `public_reply_text` varchar(1000) DEFAULT NULL,
  `public_reply_by` bigint unsigned DEFAULT NULL COMMENT 'null = sent by the free rules',
  `public_reply_id` varchar(191) DEFAULT NULL,
  `public_replied_at` datetime DEFAULT NULL,
  `private_reply_text` varchar(2000) DEFAULT NULL,
  `private_reply_id` varchar(191) DEFAULT NULL,
  `private_replied_at` datetime DEFAULT NULL,
  `is_hidden` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'hidden on Facebook, as last confirmed',
  `phone_hidden` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'hidden because it held a phone number',
  `phone` varchar(20) DEFAULT NULL COMMENT 'E.164; never shown in full (rule 20)',
  `customer_id` bigint unsigned DEFAULT NULL COMMENT 'an existing customer with that phone',
  `liked_at` datetime DEFAULT NULL,
  `removed_at` datetime DEFAULT NULL COMMENT 'removed on Facebook by its author or by us',
  `last_error` varchar(191) DEFAULT NULL,
  `checked_by` bigint unsigned DEFAULT NULL,
  `checked_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_comments_external_id_unique` (`external_id`),
  KEY `inbox_comments_post_id_foreign` (`post_id`),
  KEY `inbox_comments_saved_reply_id_foreign` (`saved_reply_id`),
  KEY `inbox_comments_public_reply_by_foreign` (`public_reply_by`),
  KEY `inbox_comments_customer_id_foreign` (`customer_id`),
  KEY `inbox_comments_checked_by_foreign` (`checked_by`),
  KEY `inbox_comments_status_id_index` (`status`,`id`),
  KEY `inbox_comments_checked_at_id_index` (`checked_at`,`id`),
  KEY `inbox_comments_kind_id_index` (`kind`,`id`),
  CONSTRAINT `inbox_comments_checked_by_foreign` FOREIGN KEY (`checked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_comments_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_comments_post_id_foreign` FOREIGN KEY (`post_id`) REFERENCES `inbox_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inbox_comments_public_reply_by_foreign` FOREIGN KEY (`public_reply_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_comments_saved_reply_id_foreign` FOREIGN KEY (`saved_reply_id`) REFERENCES `saved_replies` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_conversations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_conversations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `channel` varchar(16) NOT NULL COMMENT 'whatsapp|messenger|live_chat',
  `external_thread_id` varchar(191) NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `contact_name` varchar(120) DEFAULT NULL,
  `contact_phone` varchar(20) DEFAULT NULL COMMENT 'E.164; masked without customers.view_pii',
  `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open|resolved',
  `assigned_to` bigint unsigned DEFAULT NULL,
  `needs_human` tinyint(1) NOT NULL DEFAULT '0',
  `ai_mode` varchar(8) NOT NULL DEFAULT 'auto' COMMENT 'auto|off',
  `ai_paused_until` timestamp NULL DEFAULT NULL,
  `ai_handed_over_at` timestamp NULL DEFAULT NULL,
  `ai_handover_reason` varchar(32) DEFAULT NULL,
  `unread_count` int unsigned NOT NULL DEFAULT '0',
  `last_message_at` timestamp NULL DEFAULT NULL,
  `last_message_preview` varchar(200) DEFAULT NULL,
  `last_message_direction` varchar(8) DEFAULT NULL,
  `last_inbound_at` timestamp NULL DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `not_customer_at` timestamp NULL DEFAULT NULL,
  `not_customer_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `broadcasts_opted_out_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_conversations_channel_external_thread_id_unique` (`channel`,`external_thread_id`),
  KEY `inbox_conversations_customer_id_foreign` (`customer_id`),
  KEY `inbox_conversations_status_last_message_at_index` (`status`,`last_message_at`),
  KEY `inbox_conversations_assigned_to_status_index` (`assigned_to`,`status`),
  KEY `inbox_conversations_needs_human_status_index` (`needs_human`,`status`),
  KEY `inbox_conversations_last_message_at_index` (`last_message_at`),
  KEY `inbox_conversations_not_customer_by_foreign` (`not_customer_by`),
  KEY `inbox_conversations_channel_last_inbound_index` (`channel`,`last_inbound_at`),
  CONSTRAINT `inbox_conversations_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_conversations_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_conversations_not_customer_by_foreign` FOREIGN KEY (`not_customer_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_follow_ups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_follow_ups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint unsigned NOT NULL,
  `visit_started_at` datetime NOT NULL,
  `inbound_at` datetime NOT NULL COMMENT 'the customer''s last message seen',
  `judged_at` datetime DEFAULT NULL,
  `temperature` varchar(8) NOT NULL DEFAULT 'none' COMMENT 'hot | warm | none',
  `status` varchar(12) NOT NULL DEFAULT 'watching' COMMENT 'watching | planned | sent | replied | skipped | cancelled',
  `step` tinyint unsigned NOT NULL DEFAULT '0' COMMENT 'reminders written, 0–2',
  `next_due_at` datetime DEFAULT NULL,
  `last_sent_message_id` bigint unsigned DEFAULT NULL,
  `first_sent_at` datetime DEFAULT NULL,
  `last_sent_at` datetime DEFAULT NULL,
  `skip_reason` varchar(24) DEFAULT NULL,
  `replied_at` datetime DEFAULT NULL,
  `ordered_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_follow_ups_conversation_id_visit_started_at_unique` (`conversation_id`,`visit_started_at`),
  KEY `inbox_follow_ups_last_sent_message_id_foreign` (`last_sent_message_id`),
  KEY `inbox_follow_ups_status_next_due_at_index` (`status`,`next_due_at`),
  CONSTRAINT `inbox_follow_ups_conversation_id_foreign` FOREIGN KEY (`conversation_id`) REFERENCES `inbox_conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inbox_follow_ups_last_sent_message_id_foreign` FOREIGN KEY (`last_sent_message_id`) REFERENCES `inbox_messages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_inbound_media`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_inbound_media` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conversation_message_id` bigint unsigned NOT NULL,
  `position` tinyint unsigned NOT NULL DEFAULT '0',
  `type` varchar(16) NOT NULL COMMENT 'image | video | audio | file',
  `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending | stored | failed',
  `failure` varchar(32) DEFAULT NULL COMMENT 'gone | too_large | not_configured | refused | transport | expired',
  `source` text COMMENT 'provider CDN url or media id; null once stored',
  `disk` varchar(32) DEFAULT NULL COMMENT 'where path lives, so changing INBOX_INBOUND_DISK orphans nothing',
  `path` varchar(191) DEFAULT NULL,
  `mime` varchar(100) DEFAULT NULL,
  `filename` varchar(191) DEFAULT NULL,
  `size_bytes` int unsigned DEFAULT NULL,
  `voice` tinyint(1) NOT NULL DEFAULT '0',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `stored_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_inbound_media_conversation_message_id_position_unique` (`conversation_message_id`,`position`),
  KEY `inbox_inbound_media_status_index` (`status`),
  KEY `inbox_inbound_media_created_at_index` (`created_at`),
  CONSTRAINT `inbox_inbound_media_conversation_message_id_foreign` FOREIGN KEY (`conversation_message_id`) REFERENCES `inbox_messages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_knowledge_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_knowledge_entries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(160) NOT NULL,
  `keywords` varchar(300) DEFAULT NULL COMMENT 'extra words customers use, comma separated',
  `body` text NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inbox_knowledge_entries_updated_by_foreign` (`updated_by`),
  KEY `inbox_knowledge_entries_is_active_index` (`is_active`),
  CONSTRAINT `inbox_knowledge_entries_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_media_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_media_files` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(16) NOT NULL COMMENT 'audio | video',
  `path` varchar(191) NOT NULL,
  `mime` varchar(64) NOT NULL,
  `filename` varchar(191) NOT NULL,
  `size_bytes` int unsigned NOT NULL,
  `duration_ms` int unsigned DEFAULT NULL,
  `recorded` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'recorded in the browser',
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_media_files_path_unique` (`path`),
  KEY `inbox_media_files_uploaded_by_foreign` (`uploaded_by`),
  CONSTRAINT `inbox_media_files_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint unsigned NOT NULL,
  `channel` varchar(16) NOT NULL,
  `direction` varchar(8) NOT NULL COMMENT 'in|out',
  `kind` varchar(8) NOT NULL DEFAULT 'text' COMMENT 'text|note|system',
  `body` text,
  `system_event` varchar(24) DEFAULT NULL,
  `meta` json DEFAULT NULL,
  `sender_user_id` bigint unsigned DEFAULT NULL,
  `delivery_status` varchar(16) DEFAULT NULL COMMENT 'queued|sent|delivered|read|failed; outbound text only',
  `provider_message_id` varchar(191) DEFAULT NULL,
  `failure_code` varchar(64) DEFAULT NULL,
  `failure_reason` varchar(300) DEFAULT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `provider_sent_at` timestamp NULL DEFAULT NULL COMMENT 'inbound: the provider timestamp',
  `sent_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `failed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_messages_channel_provider_message_id_unique` (`channel`,`provider_message_id`),
  KEY `inbox_messages_sender_user_id_foreign` (`sender_user_id`),
  KEY `inbox_messages_conversation_id_id_index` (`conversation_id`,`id`),
  KEY `inbox_messages_created_at_index` (`created_at`),
  CONSTRAINT `inbox_messages_conversation_id_foreign` FOREIGN KEY (`conversation_id`) REFERENCES `inbox_conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inbox_messages_sender_user_id_foreign` FOREIGN KEY (`sender_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_posts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `external_id` varchar(191) NOT NULL COMMENT 'Graph post id, {page-id}_{post-id}',
  `platform` varchar(16) NOT NULL DEFAULT 'facebook',
  `caption` varchar(500) DEFAULT NULL COMMENT 'the post message, cut to 500 characters',
  `permalink` varchar(500) DEFAULT NULL,
  `product_id` bigint unsigned DEFAULT NULL,
  `product_source` varchar(8) DEFAULT NULL COMMENT 'caption | staff',
  `product_set_by` bigint unsigned DEFAULT NULL,
  `fetched_at` datetime DEFAULT NULL COMMENT 'caption read from Graph',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_posts_external_id_unique` (`external_id`),
  KEY `inbox_posts_product_id_foreign` (`product_id`),
  KEY `inbox_posts_product_set_by_foreign` (`product_set_by`),
  KEY `inbox_posts_platform_index` (`platform`),
  CONSTRAINT `inbox_posts_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_posts_product_set_by_foreign` FOREIGN KEY (`product_set_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_unanswered_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_unanswered_questions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `normalized` varchar(200) NOT NULL COMMENT 'ReplyText::key of the message',
  `sample` varchar(500) NOT NULL COMMENT 'the latest customer wording',
  `count` int unsigned NOT NULL DEFAULT '1',
  `first_seen_at` timestamp NOT NULL,
  `last_seen_at` timestamp NOT NULL,
  `last_conversation_id` bigint unsigned DEFAULT NULL,
  `last_message_id` bigint unsigned DEFAULT NULL COMMENT 'the newest inbox_messages row counted: a re-read burst is not counted twice',
  `dismissed_at` timestamp NULL DEFAULT NULL,
  `count_at_dismiss` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_unanswered_questions_normalized_unique` (`normalized`),
  KEY `inbox_unanswered_questions_last_conversation_id_foreign` (`last_conversation_id`),
  KEY `inbox_unanswered_questions_dismissed_at_last_seen_at_index` (`dismissed_at`,`last_seen_at`),
  KEY `inbox_unanswered_questions_last_message_id_foreign` (`last_message_id`),
  CONSTRAINT `inbox_unanswered_questions_last_conversation_id_foreign` FOREIGN KEY (`last_conversation_id`) REFERENCES `inbox_conversations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inbox_unanswered_questions_last_message_id_foreign` FOREIGN KEY (`last_message_id`) REFERENCES `inbox_messages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_webhook_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_webhook_receipts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `channel` varchar(16) NOT NULL,
  `body_sha256` varchar(64) NOT NULL,
  `payload` longtext NOT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  `events_count` smallint unsigned NOT NULL DEFAULT '0',
  `error` varchar(300) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_webhook_receipts_channel_body_sha256_unique` (`channel`,`body_sha256`),
  KEY `inbox_webhook_receipts_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_alerts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(24) NOT NULL COMMENT 'InventoryAlertKind',
  `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'InventoryAlertStatus',
  `variant_id` bigint unsigned NOT NULL,
  `location_id` bigint unsigned NOT NULL,
  `expected` int DEFAULT NULL,
  `actual` int DEFAULT NULL,
  `alert_date` date NOT NULL,
  `first_seen_at` timestamp NOT NULL,
  `last_seen_at` timestamp NOT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `acknowledged_by` bigint unsigned DEFAULT NULL,
  `acknowledged_at` timestamp NULL DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inventory_alerts_location_id_foreign` (`location_id`),
  KEY `inventory_alerts_acknowledged_by_foreign` (`acknowledged_by`),
  KEY `inventory_alerts_status_kind_index` (`status`,`kind`),
  KEY `inventory_alerts_variant_id_location_id_kind_status_index` (`variant_id`,`location_id`,`kind`,`status`),
  KEY `inventory_alerts_alert_date_kind_index` (`alert_date`,`kind`),
  CONSTRAINT `inventory_alerts_acknowledged_by_foreign` FOREIGN KEY (`acknowledged_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_alerts_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_alerts_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `invoice_number_sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoice_number_sequences` (
  `series` varchar(8) NOT NULL COMMENT 'INV | PINV',
  `year` smallint unsigned NOT NULL COMMENT 'Dhaka calendar year',
  `last_value` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`series`,`year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(16) NOT NULL COMMENT 'sales | purchase',
  `kind` varchar(16) NOT NULL DEFAULT 'original' COMMENT 'original | supplementary',
  `original_invoice_id` bigint unsigned DEFAULT NULL,
  `source_type` varchar(32) DEFAULT NULL COMMENT 'order_edit (supplementary invoices)',
  `source_id` bigint unsigned DEFAULT NULL,
  `series` varchar(8) NOT NULL,
  `year` smallint unsigned NOT NULL,
  `sequence` int unsigned NOT NULL,
  `number` varchar(32) NOT NULL,
  `order_id` bigint unsigned DEFAULT NULL,
  `order_event_id` bigint unsigned DEFAULT NULL COMMENT 'last order_events id the snapshot reflects',
  `purchase_id` bigint unsigned DEFAULT NULL,
  `reference` varchar(32) NOT NULL COMMENT 'order or PO number at issue',
  `issued_to` json NOT NULL,
  `issued_by` json NOT NULL,
  `lines` json NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'BDT',
  `subtotal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `shipping` decimal(14,2) NOT NULL DEFAULT '0.00',
  `tax` decimal(14,2) NOT NULL DEFAULT '0.00',
  `total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `paid` decimal(14,2) NOT NULL DEFAULT '0.00',
  `due` decimal(14,2) NOT NULL DEFAULT '0.00',
  `payment_method` varchar(32) DEFAULT NULL,
  `amount_in_words` varchar(255) DEFAULT NULL,
  `issued_at` timestamp NOT NULL,
  `due_at` timestamp NULL DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `template` varchar(32) NOT NULL DEFAULT 'standard',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `original_order_key` bigint unsigned GENERATED ALWAYS AS ((case when (`kind` = _utf8mb4'original') then `order_id` end)) VIRTUAL,
  `amount_in_words_bn` varchar(400) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoices_series_seq_unique` (`series`,`year`,`sequence`),
  UNIQUE KEY `invoices_number_unique` (`number`),
  UNIQUE KEY `invoices_type_purchase_unique` (`type`,`purchase_id`),
  UNIQUE KEY `invoices_source_unique` (`source_type`,`source_id`),
  UNIQUE KEY `invoices_type_original_order_unique` (`type`,`original_order_key`),
  KEY `invoices_purchase_id_foreign` (`purchase_id`),
  KEY `invoices_created_by_foreign` (`created_by`),
  KEY `invoices_type_issued_idx` (`type`,`issued_at`),
  KEY `invoices_original_invoice_id_foreign` (`original_invoice_id`),
  KEY `invoices_order_kind_idx` (`order_id`,`kind`),
  KEY `invoices_issued_at_id_idx` (`issued_at`,`id`),
  KEY `invoices_order_event_id_foreign` (`order_event_id`),
  CONSTRAINT `invoices_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_order_event_id_foreign` FOREIGN KEY (`order_event_id`) REFERENCES `order_events` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoices_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoices_original_invoice_id_foreign` FOREIGN KEY (`original_invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoices_purchase_id_foreign` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` smallint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `live_chat_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `live_chat_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(26) NOT NULL COMMENT 'ULID; the conversation thread id is lc:{public_id}',
  `token_hash` char(64) NOT NULL COMMENT 'sha256 of the visitor token; the token itself is never stored',
  `conversation_id` bigint unsigned DEFAULT NULL,
  `locale` varchar(2) NOT NULL DEFAULT 'bn',
  `visitor_name` varchar(80) DEFAULT NULL,
  `visitor_phone` varchar(20) DEFAULT NULL COMMENT 'E.164; masked without customers.view_pii',
  `customer_id` bigint unsigned DEFAULT NULL COMMENT 'matched by phone; NOT verified',
  `device` varchar(16) DEFAULT NULL COMMENT 'mobile|tablet|desktop, from the user agent; the agent is not stored',
  `visit_count` int unsigned NOT NULL DEFAULT '1',
  `visit_started_at` timestamp NULL DEFAULT NULL,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `visitor_typing_until` timestamp NULL DEFAULT NULL,
  `shop_typing_until` timestamp NULL DEFAULT NULL,
  `left_at` timestamp NULL DEFAULT NULL,
  `left_message_at` timestamp NULL DEFAULT NULL COMMENT 'used the offline leave-a-message form',
  `current_path` varchar(255) DEFAULT NULL COMMENT 'path only, never a query string',
  `source` varchar(40) DEFAULT NULL COMMENT 'this visit: direct, google, facebook, a referrer host or a utm_source',
  `started_path` varchar(255) DEFAULT NULL,
  `started_source` varchar(40) DEFAULT NULL,
  `pages` json DEFAULT NULL COMMENT 'this visit, newest last, at most 10 {path, at}',
  `expires_at` timestamp NOT NULL COMMENT 'sliding: 30 days after the last activity',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `live_chat_sessions_public_id_unique` (`public_id`),
  UNIQUE KEY `live_chat_sessions_token_hash_unique` (`token_hash`),
  UNIQUE KEY `live_chat_sessions_conversation_id_unique` (`conversation_id`),
  KEY `live_chat_sessions_customer_id_foreign` (`customer_id`),
  KEY `live_chat_sessions_expires_at_index` (`expires_at`),
  KEY `live_chat_sessions_last_seen_at_index` (`last_seen_at`),
  CONSTRAINT `live_chat_sessions_conversation_id_foreign` FOREIGN KEY (`conversation_id`) REFERENCES `inbox_conversations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `live_chat_sessions_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `loyalty_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loyalty_accounts` (
  `customer_id` bigint unsigned NOT NULL,
  `points_balance` int NOT NULL DEFAULT '0',
  `points_earned` int unsigned NOT NULL DEFAULT '0' COMMENT 'earned + bonus, lifetime',
  `points_reversed` int unsigned NOT NULL DEFAULT '0' COMMENT 'taken back on refunds and returns, lifetime',
  `points_adjusted` int NOT NULL DEFAULT '0' COMMENT 'net staff adjustments, lifetime',
  `last_activity_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`customer_id`),
  KEY `loyalty_accounts_points_balance_index` (`points_balance`),
  CONSTRAINT `loyalty_accounts_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `loyalty_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loyalty_transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `type` varchar(20) NOT NULL COMMENT 'earned | bonus | adjusted | reversed',
  `points` int NOT NULL COMMENT 'signed: + credit, − debit',
  `balance_after` int NOT NULL,
  `basis_amount` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'goods value toward the tier; − on a reversal',
  `order_id` bigint unsigned DEFAULT NULL,
  `source_type` varchar(30) DEFAULT NULL COMMENT 'order | refund | return | adjustment',
  `source_id` bigint unsigned DEFAULT NULL,
  `idempotency_key` varchar(120) NOT NULL,
  `tier_code` varchar(30) DEFAULT NULL COMMENT 'tier whose multiplier applied (earned rows)',
  `multiplier` decimal(5,2) DEFAULT NULL,
  `reason` varchar(40) DEFAULT NULL COMMENT 'AdjustmentReason code (adjusted rows)',
  `note` varchar(500) DEFAULT NULL COMMENT 'staff-only note for the log',
  `created_by` bigint unsigned DEFAULT NULL,
  `occurred_on` date NOT NULL COMMENT 'Dhaka date (rule 11)',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `loyalty_transactions_idempotency_key_unique` (`idempotency_key`),
  KEY `loyalty_transactions_created_by_foreign` (`created_by`),
  KEY `loyalty_transactions_customer_id_id_index` (`customer_id`,`id`),
  KEY `loyalty_transactions_order_id_type_index` (`order_id`,`type`),
  KEY `loyalty_transactions_occurred_on_type_index` (`occurred_on`,`type`),
  CONSTRAINT `loyalty_transactions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `loyalty_transactions_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `loyalty_transactions_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_cod_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `manual_cod_receipts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `received_on` date NOT NULL COMMENT 'Dhaka calendar date',
  `reference` varchar(120) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `recorded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `manual_cod_receipts_recorded_by_foreign` (`recorded_by`),
  KEY `manual_cod_receipts_order_id_index` (`order_id`),
  CONSTRAINT `manual_cod_receipts_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `manual_cod_receipts_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `media`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `media` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(16) NOT NULL,
  `folder_id` bigint unsigned DEFAULT NULL,
  `filename` varchar(191) NOT NULL,
  `caption` varchar(500) DEFAULT NULL,
  `alt_text` varchar(255) DEFAULT NULL,
  `alt_text_bn` varchar(255) DEFAULT NULL,
  `base_path` varchar(191) NOT NULL,
  `mime` varchar(64) NOT NULL,
  `original_mime` varchar(64) NOT NULL,
  `processing_status` varchar(16) NOT NULL DEFAULT 'ready',
  `width` int unsigned DEFAULT NULL,
  `height` int unsigned DEFAULT NULL,
  `original_size_bytes` bigint unsigned NOT NULL DEFAULT '0',
  `master_bytes` bigint unsigned NOT NULL DEFAULT '0',
  `renditions_bytes` bigint unsigned NOT NULL DEFAULT '0',
  `size_bytes` bigint unsigned NOT NULL DEFAULT '0',
  `renditions` json DEFAULT NULL,
  `origin` varchar(16) NOT NULL DEFAULT 'library',
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `media_base_path_unique` (`base_path`),
  KEY `media_uploaded_by_foreign` (`uploaded_by`),
  KEY `media_folder_id_id_index` (`folder_id`,`id`),
  KEY `media_kind_id_index` (`kind`,`id`),
  KEY `media_filename_index` (`filename`),
  KEY `media_created_at_index` (`created_at`),
  CONSTRAINT `media_folder_id_foreign` FOREIGN KEY (`folder_id`) REFERENCES `media_folders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `media_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `media_folders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `media_folders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `name_key` varchar(60) NOT NULL,
  `system_key` varchar(32) DEFAULT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '100',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `media_folders_name_key_unique` (`name_key`),
  UNIQUE KEY `media_folders_system_key_unique` (`system_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `menu_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `menu_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `menu_id` bigint unsigned NOT NULL,
  `parent_id` bigint unsigned DEFAULT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  `label` varchar(80) NOT NULL,
  `label_bn` varchar(80) DEFAULT NULL,
  `link_type` varchar(16) NOT NULL,
  `link_id` bigint unsigned DEFAULT NULL,
  `url` varchar(2048) DEFAULT NULL,
  `is_visible` tinyint(1) NOT NULL DEFAULT '1',
  `open_in_new_tab` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `menu_items_parent_id_foreign` (`parent_id`),
  KEY `menu_items_menu_id_parent_id_position_index` (`menu_id`,`parent_id`,`position`),
  KEY `menu_items_link_type_link_id_index` (`link_type`,`link_id`),
  CONSTRAINT `menu_items_menu_id_foreign` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`) ON DELETE CASCADE,
  CONSTRAINT `menu_items_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `menu_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `menus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `menus` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `location` varchar(16) NOT NULL COMMENT 'header|footer|mobile',
  `is_published` tinyint(1) NOT NULL DEFAULT '0',
  `published_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `menus_location_unique` (`location`),
  KEY `menus_updated_by_foreign` (`updated_by`),
  CONSTRAINT `menus_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `messenger_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `messenger_templates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `template_key` varchar(64) NOT NULL COMMENT 'notification_templates.key',
  `locale` varchar(5) NOT NULL COMMENT 'en | bn',
  `meta_name` varchar(128) NOT NULL,
  `meta_language` varchar(16) NOT NULL,
  `meta_template_id` varchar(64) DEFAULT NULL,
  `status` varchar(16) NOT NULL COMMENT 'WhatsAppApprovalStatus',
  `body` text NOT NULL COMMENT 'Exactly what was sent to Meta',
  `error` varchar(500) DEFAULT NULL,
  `synced_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `messenger_templates_meta_name_meta_language_unique` (`meta_name`,`meta_language`),
  KEY `messenger_templates_template_key_locale_index` (`template_key`,`locale`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `model_has_permissions` (
  `permission_id` bigint unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model_has_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `model_has_roles` (
  `role_id` bigint unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `monitoring_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `monitoring_alerts` (
  `name` varchar(64) NOT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'ok' COMMENT 'AlertState: ok|firing',
  `severity` varchar(16) DEFAULT NULL COMMENT 'AlertSeverity: warning|critical',
  `summary` varchar(500) DEFAULT NULL,
  `fired_at` timestamp NULL DEFAULT NULL,
  `last_notified_at` timestamp NULL DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `notify_count` int unsigned NOT NULL DEFAULT '0',
  `last_checked_at` timestamp NULL DEFAULT NULL,
  `last_test_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `channel` varchar(16) NOT NULL,
  `template` varchar(64) NOT NULL,
  `category` varchar(32) NOT NULL,
  `locale` varchar(5) NOT NULL,
  `recipient` varchar(64) DEFAULT NULL,
  `recipient_hash` char(64) DEFAULT NULL,
  `notifiable_type` varchar(64) DEFAULT NULL,
  `notifiable_id` bigint unsigned DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `status` varchar(16) NOT NULL,
  `provider` varchar(32) DEFAULT NULL,
  `provider_message_id` varchar(128) DEFAULT NULL,
  `segments` smallint unsigned DEFAULT NULL,
  `encoding` varchar(8) DEFAULT NULL,
  `cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `error` text,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `fallback_of_id` bigint unsigned DEFAULT NULL,
  `queued_at` timestamp NULL DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `failed_at` timestamp NULL DEFAULT NULL,
  `delivery_status` varchar(16) DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `delivery_error` varchar(300) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notification_logs_fallback_of_id_foreign` (`fallback_of_id`),
  KEY `notification_logs_status_id_index` (`status`,`id`),
  KEY `notification_logs_channel_id_index` (`channel`,`id`),
  KEY `notification_logs_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`),
  KEY `notification_logs_recipient_hash_index` (`recipient_hash`),
  KEY `notification_logs_template_channel_index` (`template`,`channel`),
  KEY `notification_logs_channel_provider_message_id_index` (`channel`,`provider_message_id`),
  CONSTRAINT `notification_logs_fallback_of_id_foreign` FOREIGN KEY (`fallback_of_id`) REFERENCES `notification_logs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification_preferences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_preferences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `channel` varchar(16) NOT NULL,
  `category` varchar(32) NOT NULL,
  `enabled` tinyint(1) NOT NULL,
  `source` varchar(16) NOT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_preferences_customer_id_channel_category_unique` (`customer_id`,`channel`,`category`),
  KEY `notification_preferences_updated_by_foreign` (`updated_by`),
  CONSTRAINT `notification_preferences_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notification_preferences_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification_template_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_template_versions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `notification_template_id` bigint unsigned NOT NULL,
  `version` int unsigned NOT NULL,
  `subject_en` varchar(150) DEFAULT NULL,
  `subject_bn` varchar(150) DEFAULT NULL,
  `preheader_en` varchar(200) DEFAULT NULL,
  `preheader_bn` varchar(200) DEFAULT NULL,
  `body_en` text NOT NULL,
  `body_bn` text NOT NULL,
  `restored_from` int unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ntv_template_version_unique` (`notification_template_id`,`version`),
  KEY `notification_template_versions_created_by_foreign` (`created_by`),
  CONSTRAINT `notification_template_versions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notification_template_versions_notification_template_id_foreign` FOREIGN KEY (`notification_template_id`) REFERENCES `notification_templates` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_templates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(64) NOT NULL,
  `channel` varchar(16) NOT NULL,
  `category` varchar(32) NOT NULL,
  `kind` varchar(16) NOT NULL DEFAULT 'system',
  `name_en` varchar(120) DEFAULT NULL,
  `name_bn` varchar(120) DEFAULT NULL,
  `custom_variables` json DEFAULT NULL,
  `subject_en` varchar(150) DEFAULT NULL,
  `subject_bn` varchar(150) DEFAULT NULL,
  `preheader_en` varchar(200) DEFAULT NULL,
  `preheader_bn` varchar(200) DEFAULT NULL,
  `body_en` text NOT NULL,
  `body_bn` text NOT NULL,
  `provider_template` varchar(100) DEFAULT NULL,
  `whatsapp_status` varchar(16) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `archived_at` timestamp NULL DEFAULT NULL,
  `chars_en` smallint unsigned DEFAULT NULL,
  `chars_bn` smallint unsigned DEFAULT NULL,
  `segments_en` tinyint unsigned DEFAULT NULL,
  `segments_bn` tinyint unsigned DEFAULT NULL,
  `encoding_en` varchar(8) DEFAULT NULL,
  `encoding_bn` varchar(8) DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_templates_key_channel_unique` (`key`,`channel`),
  KEY `notification_templates_updated_by_foreign` (`updated_by`),
  KEY `notification_templates_channel_index` (`channel`),
  KEY `notification_templates_created_by_foreign` (`created_by`),
  KEY `notification_templates_kind_archived_at_index` (`kind`,`archived_at`),
  CONSTRAINT `notification_templates_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notification_templates_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `type` varchar(32) NOT NULL COMMENT 'OrderEventType',
  `field` varchar(24) DEFAULT NULL COMMENT 'status|payment_status|fulfillment_status',
  `from_status` varchar(24) DEFAULT NULL,
  `to_status` varchar(24) DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `meta` json DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `is_customer_visible` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_events_user_id_foreign` (`user_id`),
  KEY `order_events_order_id_id_index` (`order_id`,`id`),
  CONSTRAINT `order_events_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `order_events_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_financials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_financials` (
  `order_id` bigint unsigned NOT NULL,
  `revenue` decimal(14,2) NOT NULL DEFAULT '0.00',
  `cogs` decimal(14,2) NOT NULL DEFAULT '0.00',
  `gross_profit` decimal(14,2) NOT NULL DEFAULT '0.00',
  `discount_cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `courier_charge` decimal(14,2) NOT NULL DEFAULT '0.00',
  `courier_cod_fee` decimal(14,2) NOT NULL DEFAULT '0.00',
  `courier_return_charge` decimal(14,2) NOT NULL DEFAULT '0.00',
  `gateway_fee` decimal(14,2) NOT NULL DEFAULT '0.00',
  `packaging_cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `allocated_marketing_cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `refund_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `return_loss` decimal(14,2) NOT NULL DEFAULT '0.00',
  `net_profit` decimal(14,2) NOT NULL DEFAULT '0.00',
  `margin_percent` decimal(7,2) DEFAULT NULL,
  `computed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`order_id`),
  CONSTRAINT `order_financials_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `product_id` bigint unsigned DEFAULT NULL,
  `product_name` varchar(255) NOT NULL,
  `product_name_bn` varchar(255) DEFAULT NULL,
  `variant_name` varchar(160) DEFAULT NULL,
  `sku` varchar(64) NOT NULL,
  `image_path` varchar(500) DEFAULT NULL,
  `variant_attributes` json DEFAULT NULL COMMENT '§3.4 `attributes`: renamed, it shadows Eloquent''s $attributes',
  `unit_price` decimal(14,2) NOT NULL,
  `quantity` int unsigned NOT NULL,
  `discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `tax` decimal(14,2) NOT NULL DEFAULT '0.00',
  `line_total` decimal(14,2) NOT NULL,
  `cost_price_snapshot` decimal(14,4) NOT NULL,
  `quantity_shipped` int unsigned NOT NULL DEFAULT '0',
  `quantity_returned` int unsigned NOT NULL DEFAULT '0',
  `quantity_refunded` int unsigned NOT NULL DEFAULT '0',
  `recommendation_source` varchar(32) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_items_order_id_index` (`order_id`),
  KEY `order_items_variant_id_created_at_index` (`variant_id`,`created_at`),
  KEY `order_items_product_id_index` (`product_id`),
  CONSTRAINT `order_items_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `order_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `order_items_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_notes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `body` text NOT NULL,
  `is_customer_visible` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_notes_user_id_foreign` (`user_id`),
  KEY `order_notes_order_id_id_index` (`order_id`,`id`),
  CONSTRAINT `order_notes_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `order_notes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_number_sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_number_sequences` (
  `year` smallint unsigned NOT NULL COMMENT 'Dhaka calendar year',
  `last_value` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_return_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_return_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_return_id` bigint unsigned NOT NULL,
  `order_item_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  `quantity_resellable` int unsigned DEFAULT NULL COMMENT 'set at inspection',
  `quantity_damaged` int unsigned DEFAULT NULL COMMENT 'set at inspection',
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_return_items_order_return_id_order_item_id_unique` (`order_return_id`,`order_item_id`),
  KEY `order_return_items_order_item_id_foreign` (`order_item_id`),
  CONSTRAINT `order_return_items_order_item_id_foreign` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `order_return_items_order_return_id_foreign` FOREIGN KEY (`order_return_id`) REFERENCES `order_returns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_returns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_returns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `number` varchar(24) NOT NULL COMMENT 'RMA-YY-NNNNN',
  `order_id` bigint unsigned NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'requested' COMMENT 'ReturnStatus',
  `reason` varchar(24) NOT NULL COMMENT 'ReturnReason',
  `reason_note` varchar(500) DEFAULT NULL,
  `refund_shipping` tinyint(1) NOT NULL DEFAULT '0',
  `refund_id` bigint unsigned DEFAULT NULL,
  `requested_by` bigint unsigned DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `inspected_by` bigint unsigned DEFAULT NULL,
  `inspected_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_returns_number_unique` (`number`),
  KEY `order_returns_refund_id_foreign` (`refund_id`),
  KEY `order_returns_requested_by_foreign` (`requested_by`),
  KEY `order_returns_inspected_by_foreign` (`inspected_by`),
  KEY `order_returns_order_id_index` (`order_id`),
  KEY `order_returns_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `order_returns_inspected_by_foreign` FOREIGN KEY (`inspected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `order_returns_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `order_returns_refund_id_foreign` FOREIGN KEY (`refund_id`) REFERENCES `refunds` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `order_returns_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_tracking_contexts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_tracking_contexts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `client_ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(512) DEFAULT NULL,
  `ga_client_id` varchar(100) DEFAULT NULL,
  `ga_session_id` varchar(100) DEFAULT NULL,
  `fbp` varchar(255) DEFAULT NULL,
  `fbc` varchar(255) DEFAULT NULL,
  `event_source_url` varchar(2048) DEFAULT NULL,
  `consent` json DEFAULT NULL,
  `redacted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_tracking_contexts_order_id_unique` (`order_id`),
  KEY `order_tracking_contexts_created_at_index` (`created_at`),
  CONSTRAINT `order_tracking_contexts_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `number` varchar(20) NOT NULL COMMENT 'TMB-YY-NNNNN',
  `customer_id` bigint unsigned NOT NULL,
  `cart_id` bigint unsigned DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'pending' COMMENT 'OrderStatus',
  `payment_status` varchar(24) NOT NULL DEFAULT 'unpaid' COMMENT 'OrderPaymentStatus',
  `fulfillment_status` varchar(24) NOT NULL DEFAULT 'unfulfilled' COMMENT 'FulfillmentStatus',
  `source` varchar(16) NOT NULL DEFAULT 'web' COMMENT 'OrderSource',
  `channel_reference` varchar(191) DEFAULT NULL,
  `payment_method` varchar(24) DEFAULT NULL COMMENT 'PaymentMethod of the first payment',
  `currency` char(3) NOT NULL DEFAULT 'BDT',
  `subtotal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `discount_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `coupon_code` varchar(64) DEFAULT NULL,
  `coupon_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `promotion_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `manual_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `shipping_charge` decimal(14,2) NOT NULL DEFAULT '0.00',
  `shipping_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `tax_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `grand_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `paid_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `due_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `refunded_total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `shipping_name` varchar(160) NOT NULL,
  `shipping_phone` varchar(16) NOT NULL COMMENT 'E.164',
  `shipping_alt_phone` varchar(16) DEFAULT NULL,
  `shipping_division_id` bigint unsigned DEFAULT NULL,
  `shipping_district_id` bigint unsigned DEFAULT NULL,
  `shipping_upazila_id` bigint unsigned DEFAULT NULL,
  `shipping_division` varchar(128) DEFAULT NULL,
  `shipping_district` varchar(128) DEFAULT NULL,
  `shipping_upazila` varchar(128) DEFAULT NULL,
  `shipping_area` varchar(160) DEFAULT NULL,
  `shipping_address` varchar(500) NOT NULL,
  `shipping_landmark` varchar(255) DEFAULT NULL,
  `shipping_postcode` varchar(8) DEFAULT NULL,
  `billing_name` varchar(160) DEFAULT NULL,
  `billing_phone` varchar(16) DEFAULT NULL,
  `billing_division` varchar(128) DEFAULT NULL,
  `billing_district` varchar(128) DEFAULT NULL,
  `billing_upazila` varchar(128) DEFAULT NULL,
  `billing_area` varchar(160) DEFAULT NULL,
  `billing_address` varchar(500) DEFAULT NULL,
  `billing_landmark` varchar(255) DEFAULT NULL,
  `customer_note` text,
  `internal_note` text,
  `gift_message` varchar(500) DEFAULT NULL,
  `is_gift` tinyint(1) NOT NULL DEFAULT '0',
  `risk_score` tinyint unsigned DEFAULT NULL,
  `risk_level` varchar(8) DEFAULT NULL COMMENT 'low|medium|high',
  `risk_flags` json DEFAULT NULL,
  `verification_status` varchar(16) NOT NULL DEFAULT 'not_required' COMMENT 'VerificationStatus',
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `placed_at` timestamp NULL DEFAULT NULL,
  `confirmed_at` timestamp NULL DEFAULT NULL,
  `packed_at` timestamp NULL DEFAULT NULL,
  `shipped_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `returned_at` timestamp NULL DEFAULT NULL,
  `cancel_reason` varchar(32) DEFAULT NULL COMMENT 'CancellationReason',
  `cancel_note` varchar(500) DEFAULT NULL,
  `return_reason` varchar(500) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `utm_source` varchar(128) DEFAULT NULL,
  `utm_medium` varchar(128) DEFAULT NULL,
  `utm_campaign` varchar(128) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `orders_number_unique` (`number`),
  KEY `orders_verified_by_foreign` (`verified_by`),
  KEY `orders_created_by_foreign` (`created_by`),
  KEY `orders_status_created_at_index` (`status`,`created_at`),
  KEY `orders_payment_status_index` (`payment_status`),
  KEY `orders_customer_id_created_at_index` (`customer_id`,`created_at`),
  KEY `orders_shipping_phone_index` (`shipping_phone`),
  KEY `orders_risk_level_status_index` (`risk_level`,`status`),
  KEY `orders_delivered_at_index` (`delivered_at`),
  KEY `orders_created_at_index` (`created_at`),
  KEY `orders_placed_at_status_idx` (`placed_at`,`status`),
  KEY `orders_cancelled_at_index` (`cancelled_at`),
  KEY `orders_returned_at_index` (`returned_at`),
  KEY `orders_verification_status_created_at_index` (`verification_status`,`created_at`),
  CONSTRAINT `orders_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `orders_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payment_gateways`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_gateways` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) NOT NULL COMMENT 'PaymentMethod value of the driver',
  `name` varchar(80) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `verified` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'rule 33a spirit: no production payment while false',
  `sandbox` tinyint(1) NOT NULL DEFAULT '1',
  `credentials` text COMMENT 'encrypted JSON (rule 20)',
  `settings` json DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_gateways_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `method` varchar(24) NOT NULL COMMENT 'PaymentMethod',
  `gateway` varchar(32) DEFAULT NULL COMMENT 'driver code',
  `amount` decimal(14,2) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'BDT',
  `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'PaymentStatus',
  `transaction_id` varchar(128) DEFAULT NULL,
  `gateway_reference` varchar(191) DEFAULT NULL,
  `gateway_payload` json DEFAULT NULL,
  `fee_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `net_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `paid_at` timestamp NULL DEFAULT NULL,
  `failure_reason` varchar(500) DEFAULT NULL,
  `collected_by` bigint unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `review_reason` varchar(64) DEFAULT NULL,
  `review_flagged_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payments_transaction_id_unique` (`transaction_id`),
  KEY `payments_collected_by_foreign` (`collected_by`),
  KEY `payments_order_id_index` (`order_id`),
  KEY `payments_status_created_at_index` (`status`,`created_at`),
  KEY `payments_status_expires_at_index` (`status`,`expires_at`),
  CONSTRAINT `payments_collected_by_foreign` FOREIGN KEY (`collected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` text NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pos_due_collection_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_due_collection_allocations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `collection_id` bigint unsigned NOT NULL,
  `order_id` bigint unsigned NOT NULL,
  `payment_id` bigint unsigned NOT NULL,
  `method` varchar(24) NOT NULL COMMENT 'PaymentMethod',
  `amount` decimal(14,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_due_collection_allocations_payment_id_unique` (`payment_id`),
  KEY `pos_due_collection_allocations_collection_id_foreign` (`collection_id`),
  KEY `pos_due_collection_allocations_order_id_index` (`order_id`),
  CONSTRAINT `pos_due_collection_allocations_collection_id_foreign` FOREIGN KEY (`collection_id`) REFERENCES `pos_due_collections` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_due_collection_allocations_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_due_collection_allocations_payment_id_foreign` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pos_due_collections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_due_collections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `idempotency_key` varchar(255) DEFAULT NULL,
  `cashier_id` bigint unsigned NOT NULL,
  `collected` decimal(14,2) NOT NULL COMMENT 'Σ applied to orders',
  `tendered_total` decimal(14,2) NOT NULL COMMENT 'Σ tenders handed over, cash before change',
  `cash_tendered` decimal(14,2) NOT NULL DEFAULT '0.00',
  `change_due` decimal(14,2) NOT NULL DEFAULT '0.00',
  `remaining_due` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'Customer open due after this collection',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_due_collections_session_id_idempotency_key_unique` (`session_id`,`idempotency_key`),
  KEY `pos_due_collections_cashier_id_foreign` (`cashier_id`),
  KEY `pos_due_collections_customer_id_created_at_index` (`customer_id`,`created_at`),
  CONSTRAINT `pos_due_collections_cashier_id_foreign` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_due_collections_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_due_collections_session_id_foreign` FOREIGN KEY (`session_id`) REFERENCES `pos_sessions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pos_held_sales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_held_sales` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  `label` varchar(80) DEFAULT NULL,
  `lines` json NOT NULL,
  `coupon_code` varchar(64) DEFAULT NULL,
  `customer_phone` varchar(16) DEFAULT NULL COMMENT 'E.164',
  `customer_name` varchar(160) DEFAULT NULL,
  `held_by` bigint unsigned NOT NULL,
  `resumed_at` timestamp NULL DEFAULT NULL,
  `resumed_by` bigint unsigned DEFAULT NULL,
  `discarded_at` timestamp NULL DEFAULT NULL,
  `discarded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pos_held_sales_held_by_foreign` (`held_by`),
  KEY `pos_held_sales_resumed_by_foreign` (`resumed_by`),
  KEY `pos_held_sales_session_id_resumed_at_index` (`session_id`,`resumed_at`),
  KEY `pos_held_sales_discarded_by_foreign` (`discarded_by`),
  CONSTRAINT `pos_held_sales_discarded_by_foreign` FOREIGN KEY (`discarded_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_held_sales_held_by_foreign` FOREIGN KEY (`held_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_held_sales_resumed_by_foreign` FOREIGN KEY (`resumed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_held_sales_session_id_foreign` FOREIGN KEY (`session_id`) REFERENCES `pos_sessions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pos_sales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_sales` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  `order_id` bigint unsigned NOT NULL,
  `idempotency_key` varchar(255) DEFAULT NULL,
  `cashier_id` bigint unsigned NOT NULL,
  `grand_total` decimal(14,2) NOT NULL,
  `manual_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `discount_type` varchar(8) DEFAULT NULL COMMENT 'percent | amount',
  `discount_value` decimal(14,2) DEFAULT NULL,
  `discount_reason` varchar(160) DEFAULT NULL,
  `tendered_total` decimal(14,2) NOT NULL COMMENT 'Σ tenders handed over, cash before change',
  `cash_tendered` decimal(14,2) NOT NULL DEFAULT '0.00',
  `change_due` decimal(14,2) NOT NULL DEFAULT '0.00',
  `due_amount` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'Put on the customer''s due: no payment row',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_sales_order_id_unique` (`order_id`),
  UNIQUE KEY `pos_sales_session_id_idempotency_key_unique` (`session_id`,`idempotency_key`),
  KEY `pos_sales_cashier_id_foreign` (`cashier_id`),
  KEY `pos_sales_created_at_index` (`created_at`),
  CONSTRAINT `pos_sales_cashier_id_foreign` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_sales_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_sales_session_id_foreign` FOREIGN KEY (`session_id`) REFERENCES `pos_sessions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pos_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `location_id` bigint unsigned NOT NULL,
  `register` varchar(40) NOT NULL COMMENT 'e.g. "Register 1"',
  `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'PosSessionStatus',
  `open_key` varchar(80) DEFAULT NULL COMMENT 'location:register while open, else NULL',
  `cashier_open_key` varchar(40) DEFAULT NULL COMMENT 'user id while open, else NULL',
  `opened_by` bigint unsigned NOT NULL,
  `opened_at` timestamp NOT NULL,
  `opening_float` decimal(14,2) NOT NULL DEFAULT '0.00',
  `closed_by` bigint unsigned DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `expected_cash` decimal(14,2) DEFAULT NULL,
  `counted_cash` decimal(14,2) DEFAULT NULL,
  `over_short` decimal(14,2) DEFAULT NULL COMMENT 'counted − expected; negative = short',
  `close_note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_sessions_open_key_unique` (`open_key`),
  UNIQUE KEY `pos_sessions_cashier_open_key_unique` (`cashier_open_key`),
  KEY `pos_sessions_closed_by_foreign` (`closed_by`),
  KEY `pos_sessions_location_id_status_index` (`location_id`,`status`),
  KEY `pos_sessions_opened_by_status_index` (`opened_by`,`status`),
  KEY `pos_sessions_opened_at_index` (`opened_at`),
  CONSTRAINT `pos_sessions_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_sessions_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pos_sessions_opened_by_foreign` FOREIGN KEY (`opened_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_attribute_values`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_attribute_values` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `attribute_id` bigint unsigned NOT NULL,
  `value` varchar(80) NOT NULL,
  `value_bn` varchar(80) DEFAULT NULL,
  `slug` varchar(64) NOT NULL,
  `color_hex` char(7) DEFAULT NULL COMMENT '#RRGGBB, colour-type attributes only',
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_attribute_values_attribute_id_slug_unique` (`attribute_id`,`slug`),
  KEY `product_attribute_values_attribute_id_position_index` (`attribute_id`,`position`),
  CONSTRAINT `product_attribute_values_attribute_id_foreign` FOREIGN KEY (`attribute_id`) REFERENCES `product_attributes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_attributes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_attributes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `name_bn` varchar(80) DEFAULT NULL,
  `slug` varchar(64) NOT NULL,
  `type` varchar(16) NOT NULL DEFAULT 'select',
  `is_variant_defining` tinyint(1) NOT NULL DEFAULT '1',
  `is_filterable` tinyint(1) NOT NULL DEFAULT '1',
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_attributes_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_copurchases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_copurchases` (
  `product_id` bigint unsigned NOT NULL,
  `other_product_id` bigint unsigned NOT NULL,
  `orders_count` int unsigned NOT NULL,
  `last_ordered_at` datetime NOT NULL,
  `computed_at` datetime NOT NULL,
  PRIMARY KEY (`product_id`,`other_product_id`),
  KEY `product_copurchases_other_product_id_foreign` (`other_product_id`),
  KEY `product_copurchases_product_id_orders_count_index` (`product_id`,`orders_count`),
  CONSTRAINT `product_copurchases_other_product_id_foreign` FOREIGN KEY (`other_product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_copurchases_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_images` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `media_id` bigint unsigned DEFAULT NULL,
  `path` varchar(255) DEFAULT NULL,
  `width` smallint unsigned DEFAULT NULL,
  `height` smallint unsigned DEFAULT NULL,
  `processing_status` varchar(16) NOT NULL DEFAULT 'ready',
  `rendition_widths` json DEFAULT NULL,
  `alt_text` varchar(255) DEFAULT NULL,
  `alt_text_bn` varchar(255) DEFAULT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_images_variant_id_foreign` (`variant_id`),
  KEY `product_images_product_id_position_index` (`product_id`,`position`),
  KEY `product_images_media_id_foreign` (`media_id`),
  CONSTRAINT `product_images_media_id_foreign` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `product_images_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_images_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_import_errors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_import_errors` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_id` bigint unsigned NOT NULL,
  `row_number` int unsigned NOT NULL COMMENT '0 = the file itself',
  `sku` varchar(64) DEFAULT NULL,
  `column` varchar(64) DEFAULT NULL,
  `message` varchar(1000) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `product_import_errors_import_id_row_number_index` (`import_id`,`row_number`),
  CONSTRAINT `product_import_errors_import_id_foreign` FOREIGN KEY (`import_id`) REFERENCES `product_imports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_imports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_imports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `original_name` varchar(255) NOT NULL,
  `path` varchar(255) NOT NULL COMMENT 'on the local (private) disk',
  `format` varchar(8) NOT NULL COMMENT 'csv|xlsx',
  `status` varchar(16) NOT NULL DEFAULT 'queued',
  `total_rows` int unsigned NOT NULL DEFAULT '0',
  `processed_rows` int unsigned NOT NULL DEFAULT '0',
  `create_count` int unsigned NOT NULL DEFAULT '0',
  `update_count` int unsigned NOT NULL DEFAULT '0',
  `error_count` int unsigned NOT NULL DEFAULT '0',
  `failure_message` varchar(500) DEFAULT NULL,
  `previewed_at` timestamp NULL DEFAULT NULL,
  `committed_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_imports_user_id_created_at_index` (`user_id`,`created_at`),
  CONSTRAINT `product_imports_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_relations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_relations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `related_product_id` bigint unsigned NOT NULL,
  `type` varchar(24) NOT NULL COMMENT 'related|upsell|cross_sell|bundle|age_progression',
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `reason_note` varchar(500) DEFAULT NULL,
  `is_auto` tinyint(1) NOT NULL DEFAULT '0',
  `rule_id` bigint unsigned DEFAULT NULL COMMENT 'FK to product_relation_rules once that P2 table exists',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_relations_product_id_related_product_id_type_unique` (`product_id`,`related_product_id`,`type`),
  KEY `product_relations_related_product_id_foreign` (`related_product_id`),
  KEY `product_relations_created_by_foreign` (`created_by`),
  KEY `product_relations_product_id_type_position_index` (`product_id`,`type`,`position`),
  CONSTRAINT `product_relations_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `product_relations_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_relations_related_product_id_foreign` FOREIGN KEY (`related_product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_variants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_variants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `sku` varchar(64) NOT NULL,
  `barcode` varchar(32) DEFAULT NULL,
  `name` varchar(160) DEFAULT NULL COMMENT 'e.g. "Red / Large"',
  `name_bn` varchar(160) DEFAULT NULL,
  `cost_price` decimal(14,2) NOT NULL DEFAULT '0.00',
  `price` decimal(14,2) NOT NULL,
  `compare_at_price` decimal(14,2) DEFAULT NULL,
  `wholesale_price` decimal(14,2) DEFAULT NULL,
  `weight_grams` int unsigned NOT NULL DEFAULT '0',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `status` varchar(16) NOT NULL DEFAULT 'active' COMMENT 'active|archived',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_variants_sku_unique` (`sku`),
  UNIQUE KEY `product_variants_barcode_unique` (`barcode`),
  KEY `product_variants_product_id_status_index` (`product_id`,`status`),
  KEY `product_variants_price_index` (`price`),
  CONSTRAINT `product_variants_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) NOT NULL,
  `name_bn` varchar(160) DEFAULT NULL,
  `slug` varchar(92) NOT NULL,
  `type` varchar(16) NOT NULL COMMENT 'simple|variable',
  `brand_id` bigint unsigned DEFAULT NULL,
  `primary_category_id` bigint unsigned NOT NULL,
  `short_description` text,
  `short_description_bn` text,
  `description` longtext,
  `description_bn` longtext,
  `specifications` json DEFAULT NULL,
  `age_min_months` smallint unsigned DEFAULT NULL,
  `age_max_months` smallint unsigned DEFAULT NULL,
  `gender` varchar(16) DEFAULT NULL COMMENT 'boys|girls|unisex',
  `is_educational` tinyint(1) NOT NULL DEFAULT '0',
  `safety_note` varchar(500) DEFAULT NULL,
  `safety_note_bn` varchar(500) DEFAULT NULL,
  `warranty_months` smallint unsigned DEFAULT NULL,
  `vat_rate` decimal(5,2) NOT NULL DEFAULT '0.00',
  `bsti_certificate_no` varchar(64) DEFAULT NULL,
  `bsti_expires_on` date DEFAULT NULL,
  `bsti_certificate_path` varchar(255) DEFAULT NULL,
  `bsti_certificate_name` varchar(191) DEFAULT NULL,
  `bsti_certificate_size` int unsigned DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft|active|archived',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `channel_online_store` tinyint(1) NOT NULL DEFAULT '1',
  `channel_pos` tinyint(1) NOT NULL DEFAULT '1',
  `channel_social` tinyint(1) NOT NULL DEFAULT '0',
  `channel_google_merchant` tinyint(1) NOT NULL DEFAULT '0',
  `rating_avg` decimal(3,2) DEFAULT NULL,
  `rating_count` int unsigned NOT NULL DEFAULT '0',
  `view_count` int unsigned NOT NULL DEFAULT '0',
  `published_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `products_slug_unique` (`slug`),
  KEY `products_brand_id_foreign` (`brand_id`),
  KEY `products_status_published_at_index` (`status`,`published_at`),
  KEY `products_primary_category_id_status_index` (`primary_category_id`,`status`),
  KEY `products_is_featured_status_index` (`is_featured`,`status`),
  FULLTEXT KEY `products_name_fulltext` (`name`),
  CONSTRAINT `products_brand_id_foreign` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `products_primary_category_id_foreign` FOREIGN KEY (`primary_category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `promotion_usages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `promotion_usages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `promotion_id` bigint unsigned NOT NULL,
  `order_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `phone` varchar(16) NOT NULL,
  `discount_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `flash_units` json DEFAULT NULL,
  `used_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `promotion_usages_promotion_id_order_id_unique` (`promotion_id`,`order_id`),
  KEY `promotion_usages_promotion_id_phone_index` (`promotion_id`,`phone`),
  KEY `promotion_usages_promotion_id_customer_id_index` (`promotion_id`,`customer_id`),
  KEY `promotion_usages_order_id_index` (`order_id`),
  KEY `promotion_usages_customer_id_foreign` (`customer_id`),
  CONSTRAINT `promotion_usages_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `promotion_usages_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `promotion_usages_promotion_id_foreign` FOREIGN KEY (`promotion_id`) REFERENCES `promotions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `promotions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `promotions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `name_bn` varchar(255) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `type` varchar(30) NOT NULL,
  `priority` int NOT NULL DEFAULT '0',
  `is_stackable` tinyint(1) NOT NULL DEFAULT '1',
  `allows_coupons` tinyint(1) NOT NULL DEFAULT '1',
  `rules` json NOT NULL,
  `starts_at` timestamp NULL DEFAULT NULL,
  `ends_at` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `banner_path` varchar(255) DEFAULT NULL,
  `usage_count` int unsigned NOT NULL DEFAULT '0',
  `usage_limit_total` int unsigned DEFAULT NULL,
  `usage_limit_per_customer` int unsigned DEFAULT NULL,
  `budget` decimal(14,2) DEFAULT NULL,
  `discount_spent` decimal(14,2) NOT NULL DEFAULT '0.00',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `promotions_is_active_priority_index` (`is_active`,`priority`),
  KEY `promotions_created_by_foreign` (`created_by`),
  KEY `promotions_type_is_active_ends_at_index` (`type`,`is_active`,`ends_at`),
  CONSTRAINT `promotions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `purchase_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `purchase_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `purchase_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `quantity_ordered` int unsigned NOT NULL,
  `quantity_received` int unsigned NOT NULL DEFAULT '0',
  `unit_cost` decimal(14,4) NOT NULL,
  `landed_unit_cost` decimal(14,4) DEFAULT NULL,
  `discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `line_total` decimal(14,2) NOT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `purchase_items_purchase_id_variant_id_unique` (`purchase_id`,`variant_id`),
  KEY `purchase_items_variant_id_index` (`variant_id`),
  CONSTRAINT `purchase_items_purchase_id_foreign` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `purchase_items_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `purchase_receipt_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `purchase_receipt_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `receipt_id` bigint unsigned NOT NULL,
  `purchase_item_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  `unit_cost` decimal(14,4) NOT NULL,
  `line_value` decimal(14,2) NOT NULL,
  `allocated_cost` decimal(14,2) NOT NULL,
  `landed_unit_cost` decimal(14,4) NOT NULL,
  `avg_cost_before` decimal(14,4) NOT NULL,
  `avg_cost_after` decimal(14,4) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `purchase_receipt_items_receipt_id_foreign` (`receipt_id`),
  KEY `purchase_receipt_items_variant_id_foreign` (`variant_id`),
  KEY `purchase_receipt_items_purchase_item_id_index` (`purchase_item_id`),
  CONSTRAINT `purchase_receipt_items_purchase_item_id_foreign` FOREIGN KEY (`purchase_item_id`) REFERENCES `purchase_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `purchase_receipt_items_receipt_id_foreign` FOREIGN KEY (`receipt_id`) REFERENCES `purchase_receipts` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `purchase_receipt_items_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `purchase_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `purchase_receipts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `number` varchar(32) DEFAULT NULL,
  `purchase_id` bigint unsigned NOT NULL,
  `location_id` bigint unsigned NOT NULL,
  `received_at` timestamp NOT NULL,
  `freight` decimal(14,2) NOT NULL DEFAULT '0.00',
  `labour_cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `customs_duty` decimal(14,2) NOT NULL DEFAULT '0.00',
  `other_cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `apportion_method` varchar(16) NOT NULL DEFAULT 'value' COMMENT 'LandedCostMethod',
  `costs_paid_to_supplier` tinyint(1) NOT NULL DEFAULT '1',
  `costs_vendor` varchar(160) DEFAULT NULL,
  `costs_reference` varchar(120) DEFAULT NULL,
  `costs_payment_method` varchar(24) DEFAULT NULL COMMENT 'ExpensePaymentMethod; null = not yet paid',
  `goods_value` decimal(14,2) NOT NULL,
  `payable_amount` decimal(14,2) NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `purchase_receipts_number_unique` (`number`),
  KEY `purchase_receipts_location_id_foreign` (`location_id`),
  KEY `purchase_receipts_created_by_foreign` (`created_by`),
  KEY `purchase_receipts_purchase_id_received_at_index` (`purchase_id`,`received_at`),
  CONSTRAINT `purchase_receipts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `purchase_receipts_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `purchase_receipts_purchase_id_foreign` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `purchases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `purchases` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `number` varchar(32) DEFAULT NULL,
  `supplier_id` bigint unsigned NOT NULL,
  `location_id` bigint unsigned NOT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'draft' COMMENT 'PurchaseStatus',
  `order_date` date NOT NULL,
  `expected_date` date DEFAULT NULL,
  `ordered_at` timestamp NULL DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `closed_by` bigint unsigned DEFAULT NULL,
  `close_reason` varchar(500) DEFAULT NULL,
  `subtotal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `shipping_cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `customs_duty` decimal(14,2) NOT NULL DEFAULT '0.00',
  `other_cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `tax` decimal(14,2) NOT NULL DEFAULT '0.00',
  `total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `received_value` decimal(14,2) NOT NULL DEFAULT '0.00',
  `paid_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `due_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `supplier_invoice_no` varchar(64) DEFAULT NULL,
  `note` varchar(1000) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `purchases_number_unique` (`number`),
  KEY `purchases_location_id_foreign` (`location_id`),
  KEY `purchases_created_by_foreign` (`created_by`),
  KEY `purchases_status_created_at_index` (`status`,`created_at`),
  KEY `purchases_supplier_id_created_at_index` (`supplier_id`,`created_at`),
  KEY `purchases_closed_by_foreign` (`closed_by`),
  CONSTRAINT `purchases_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `purchases_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `purchases_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `purchases_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recommendation_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `recommendation_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `placement` varchar(32) NOT NULL COMMENT 'RecommendationPlacement value',
  `event` varchar(16) NOT NULL COMMENT 'impression|click|add_to_cart|purchased',
  `source_product_id` bigint unsigned DEFAULT NULL COMMENT 'null for cart/confirmation placements',
  `recommended_product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `session_id` varchar(64) DEFAULT NULL COMMENT 'opaque storefront session id (tm_rsid cookie)',
  `customer_id` bigint unsigned DEFAULT NULL,
  `order_id` bigint unsigned DEFAULT NULL COMMENT 'purchased events only',
  `occurred_at` datetime NOT NULL COMMENT 'UTC',
  PRIMARY KEY (`id`),
  KEY `recommendation_events_placement_occurred_at_index` (`placement`,`occurred_at`),
  KEY `reco_events_source_target_index` (`source_product_id`,`recommended_product_id`),
  KEY `recommendation_events_order_id_index` (`order_id`),
  KEY `reco_events_occurred_event_placement_index` (`occurred_at`,`event`,`placement`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `redirects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `redirects` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `from_path` varchar(512) NOT NULL,
  `to_path` varchar(2048) NOT NULL,
  `status_code` smallint unsigned NOT NULL DEFAULT '301',
  `hit_count` bigint unsigned NOT NULL DEFAULT '0',
  `last_hit_at` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `source` varchar(16) NOT NULL DEFAULT 'manual',
  `note` varchar(500) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `redirects_from_path_unique` (`from_path`),
  KEY `redirects_created_by_foreign` (`created_by`),
  KEY `redirects_is_active_from_path_index` (`is_active`,`from_path`),
  CONSTRAINT `redirects_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `refund_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `refund_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `refund_id` bigint unsigned NOT NULL,
  `order_item_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `refund_items_refund_id_order_item_id_unique` (`refund_id`,`order_item_id`),
  KEY `refund_items_order_item_id_foreign` (`order_item_id`),
  CONSTRAINT `refund_items_order_item_id_foreign` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `refund_items_refund_id_foreign` FOREIGN KEY (`refund_id`) REFERENCES `refunds` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `refunds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `refunds` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `payment_id` bigint unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `shipping_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `reason` varchar(500) NOT NULL,
  `type` varchar(8) NOT NULL COMMENT 'full|partial',
  `method` varchar(24) NOT NULL COMMENT 'PaymentMethod',
  `status` varchar(16) NOT NULL DEFAULT 'requested' COMMENT 'RefundStatus',
  `gateway_reference` varchar(191) DEFAULT NULL,
  `restock` tinyint(1) NOT NULL DEFAULT '0',
  `requested_by` bigint unsigned DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  `gateway_checked_at` timestamp NULL DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `refunds_payment_id_foreign` (`payment_id`),
  KEY `refunds_requested_by_foreign` (`requested_by`),
  KEY `refunds_approved_by_foreign` (`approved_by`),
  KEY `refunds_order_id_index` (`order_id`),
  KEY `refunds_status_created_at_index` (`status`,`created_at`),
  KEY `refunds_status_gateway_checked_at_index` (`status`,`gateway_checked_at`),
  CONSTRAINT `refunds_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `refunds_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `refunds_payment_id_foreign` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `refunds_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_schedule_recipients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_schedule_recipients` (
  `report_schedule_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`report_schedule_id`,`user_id`),
  KEY `report_schedule_recipients_user_id_index` (`user_id`),
  CONSTRAINT `report_schedule_recipients_report_schedule_id_foreign` FOREIGN KEY (`report_schedule_id`) REFERENCES `report_schedules` (`id`) ON DELETE CASCADE,
  CONSTRAINT `report_schedule_recipients_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_schedule_run_deliveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_schedule_run_deliveries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `report_schedule_run_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'queued' COMMENT 'ReportDeliveryStatus: queued|sent|skipped|failed',
  `attempts` smallint unsigned NOT NULL DEFAULT '0',
  `error` varchar(500) DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `resent_by` bigint unsigned DEFAULT NULL,
  `resent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `rs_run_deliveries_run_user_unique` (`report_schedule_run_id`,`user_id`),
  KEY `report_schedule_run_deliveries_resent_by_foreign` (`resent_by`),
  KEY `rs_run_deliveries_user_idx` (`user_id`),
  CONSTRAINT `report_schedule_run_deliveries_report_schedule_run_id_foreign` FOREIGN KEY (`report_schedule_run_id`) REFERENCES `report_schedule_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `report_schedule_run_deliveries_resent_by_foreign` FOREIGN KEY (`resent_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `report_schedule_run_deliveries_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_schedule_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_schedule_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `report_schedule_id` bigint unsigned NOT NULL,
  `period_from` date NOT NULL COMMENT 'Dhaka date, inclusive',
  `period_to` date NOT NULL COMMENT 'Dhaka date, inclusive',
  `status` varchar(16) NOT NULL DEFAULT 'queued' COMMENT 'ReportRunStatus',
  `recipients_sent` smallint unsigned NOT NULL DEFAULT '0',
  `recipients_skipped` smallint unsigned NOT NULL DEFAULT '0',
  `error` varchar(500) DEFAULT NULL,
  `due_at` timestamp NULL DEFAULT NULL COMMENT 'the scheduled send instant (UTC)',
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `resend_count` smallint unsigned NOT NULL DEFAULT '0',
  `last_resent_by` bigint unsigned DEFAULT NULL,
  `last_resent_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `report_schedule_runs_period_unique` (`report_schedule_id`,`period_from`,`period_to`),
  KEY `report_schedule_runs_status_created_at_index` (`status`,`created_at`),
  KEY `report_schedule_runs_last_resent_by_foreign` (`last_resent_by`),
  CONSTRAINT `report_schedule_runs_last_resent_by_foreign` FOREIGN KEY (`last_resent_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `report_schedule_runs_report_schedule_id_foreign` FOREIGN KEY (`report_schedule_id`) REFERENCES `report_schedules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_schedules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `report_type` varchar(24) NOT NULL COMMENT 'ReportType: sales|pnl|couriers',
  `frequency` varchar(16) NOT NULL COMMENT 'ReportFrequency: daily|weekly|monthly',
  `send_time` char(5) NOT NULL DEFAULT '08:00' COMMENT 'HH:MM, Asia/Dhaka',
  `locale` char(2) NOT NULL DEFAULT 'en' COMMENT 'en|bn',
  `format` varchar(8) NOT NULL DEFAULT 'xlsx' COMMENT 'ReportFileFormat: csv|xlsx',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `report_schedules_created_by_foreign` (`created_by`),
  KEY `report_schedules_updated_by_foreign` (`updated_by`),
  KEY `report_schedules_is_active_frequency_index` (`is_active`,`frequency`),
  CONSTRAINT `report_schedules_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `report_schedules_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `retargeting_campaigns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `retargeting_campaigns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `audience` varchar(30) NOT NULL,
  `filters` json DEFAULT NULL,
  `channel` varchar(20) NOT NULL,
  `template_key` varchar(64) DEFAULT NULL,
  `coupon_id` bigint unsigned DEFAULT NULL,
  `coupon_code` varchar(40) DEFAULT NULL,
  `utm_campaign` varchar(60) NOT NULL,
  `timing` varchar(20) NOT NULL,
  `delay` smallint unsigned DEFAULT NULL,
  `send_on` timestamp NULL DEFAULT NULL,
  `window_from` varchar(5) NOT NULL,
  `window_to` varchar(5) NOT NULL,
  `frequency_cap_days` smallint unsigned NOT NULL,
  `stop_on_order` tinyint(1) NOT NULL DEFAULT '1',
  `stop_on_reply` tinyint(1) NOT NULL DEFAULT '1',
  `status` varchar(20) NOT NULL DEFAULT 'draft',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `scheduled_by` bigint unsigned DEFAULT NULL,
  `scheduled_at` timestamp NULL DEFAULT NULL,
  `paused_by` bigint unsigned DEFAULT NULL,
  `paused_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `last_run_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `retargeting_campaigns_created_by_foreign` (`created_by`),
  KEY `retargeting_campaigns_updated_by_foreign` (`updated_by`),
  KEY `retargeting_campaigns_scheduled_by_foreign` (`scheduled_by`),
  KEY `retargeting_campaigns_paused_by_foreign` (`paused_by`),
  KEY `retargeting_campaigns_status_audience_index` (`status`,`audience`),
  KEY `retargeting_campaigns_coupon_id_foreign` (`coupon_id`),
  CONSTRAINT `retargeting_campaigns_coupon_id_foreign` FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `retargeting_campaigns_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `retargeting_campaigns_paused_by_foreign` FOREIGN KEY (`paused_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `retargeting_campaigns_scheduled_by_foreign` FOREIGN KEY (`scheduled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `retargeting_campaigns_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `retargeting_sends`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `retargeting_sends` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `campaign_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `subject` varchar(60) NOT NULL,
  `phone_hash` varchar(64) DEFAULT NULL,
  `cart_id` bigint unsigned DEFAULT NULL,
  `notification_log_id` bigint unsigned DEFAULT NULL,
  `recovered_order_id` bigint unsigned DEFAULT NULL,
  `recovered_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `retargeting_sends_campaign_id_customer_id_subject_unique` (`campaign_id`,`customer_id`,`subject`),
  KEY `retargeting_sends_recovered_order_id_foreign` (`recovered_order_id`),
  KEY `retargeting_sends_customer_id_created_at_index` (`customer_id`,`created_at`),
  KEY `retargeting_sends_cart_id_foreign` (`cart_id`),
  KEY `retargeting_sends_notification_log_id_foreign` (`notification_log_id`),
  CONSTRAINT `retargeting_sends_campaign_id_foreign` FOREIGN KEY (`campaign_id`) REFERENCES `retargeting_campaigns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `retargeting_sends_cart_id_foreign` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `retargeting_sends_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `retargeting_sends_notification_log_id_foreign` FOREIGN KEY (`notification_log_id`) REFERENCES `notification_logs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `retargeting_sends_recovered_order_id_foreign` FOREIGN KEY (`recovered_order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reviews` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `order_item_id` bigint unsigned DEFAULT NULL,
  `reviewer_name` varchar(120) NOT NULL,
  `rating` tinyint unsigned NOT NULL,
  `title` varchar(160) DEFAULT NULL,
  `body` text,
  `images` json DEFAULT NULL,
  `is_verified_purchase` tinyint(1) NOT NULL DEFAULT '0',
  `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending|approved|rejected',
  `locale` varchar(2) NOT NULL DEFAULT 'en',
  `admin_reply` text,
  `admin_reply_at` timestamp NULL DEFAULT NULL,
  `moderated_by` bigint unsigned DEFAULT NULL,
  `moderated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reviews_order_item_id_unique` (`order_item_id`),
  KEY `reviews_moderated_by_foreign` (`moderated_by`),
  KEY `reviews_product_id_status_created_at_index` (`product_id`,`status`,`created_at`),
  KEY `reviews_status_created_at_index` (`status`,`created_at`),
  KEY `reviews_customer_id_product_id_index` (`customer_id`,`product_id`),
  CONSTRAINT `reviews_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reviews_moderated_by_foreign` FOREIGN KEY (`moderated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reviews_order_item_id_foreign` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reviews_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `risk_verification_calls`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `risk_verification_calls` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `phone` varchar(16) NOT NULL COMMENT 'E.164 called',
  `outcome` varchar(24) NOT NULL COMMENT 'CallOutcome',
  `note` varchar(1000) DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `risk_verification_calls_user_id_foreign` (`user_id`),
  KEY `risk_verification_calls_order_id_created_at_index` (`order_id`,`created_at`),
  KEY `risk_verification_calls_phone_index` (`phone`),
  CONSTRAINT `risk_verification_calls_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `risk_verification_calls_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `role_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_has_permissions` (
  `permission_id` bigint unsigned NOT NULL,
  `role_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `saved_replies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `saved_replies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `shortcut` varchar(40) NOT NULL COMMENT 'typed after / in the composer; lower-case letters, digits, dashes',
  `folder` varchar(40) DEFAULT NULL,
  `owner_user_id` bigint unsigned DEFAULT NULL COMMENT 'null = shared with the team',
  `auto_send` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'answer matching customer messages by itself (shared replies only)',
  `comment_enabled` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'answer matching Facebook comments, free (shared only)',
  `comment_public_text` varchar(500) DEFAULT NULL,
  `comment_variants` json DEFAULT NULL COMMENT 'other wordings of the public line',
  `comment_use_count` int unsigned NOT NULL DEFAULT '0',
  `use_count` int unsigned NOT NULL DEFAULT '0',
  `last_used_at` timestamp NULL DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `saved_replies_shortcut_unique` (`shortcut`),
  KEY `saved_replies_owner_user_id_foreign` (`owner_user_id`),
  KEY `saved_replies_created_by_foreign` (`created_by`),
  KEY `saved_replies_updated_by_foreign` (`updated_by`),
  KEY `saved_replies_archived_at_owner_user_id_index` (`archived_at`,`owner_user_id`),
  CONSTRAINT `saved_replies_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `saved_replies_owner_user_id_foreign` FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `saved_replies_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `saved_reply_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `saved_reply_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `saved_reply_id` bigint unsigned NOT NULL,
  `position` tinyint unsigned NOT NULL,
  `kind` varchar(16) NOT NULL COMMENT 'text | product',
  `body` text,
  `product_id` bigint unsigned DEFAULT NULL,
  `media_id` bigint unsigned DEFAULT NULL,
  `inbox_media_file_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `saved_reply_messages_saved_reply_id_position_unique` (`saved_reply_id`,`position`),
  KEY `saved_reply_messages_product_id_foreign` (`product_id`),
  KEY `saved_reply_messages_media_id_foreign` (`media_id`),
  KEY `saved_reply_messages_inbox_media_file_id_foreign` (`inbox_media_file_id`),
  CONSTRAINT `saved_reply_messages_inbox_media_file_id_foreign` FOREIGN KEY (`inbox_media_file_id`) REFERENCES `inbox_media_files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `saved_reply_messages_media_id_foreign` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE SET NULL,
  CONSTRAINT `saved_reply_messages_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `saved_reply_messages_saved_reply_id_foreign` FOREIGN KEY (`saved_reply_id`) REFERENCES `saved_replies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `saved_reply_triggers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `saved_reply_triggers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `saved_reply_id` bigint unsigned NOT NULL,
  `kind` varchar(8) NOT NULL COMMENT 'exact | words',
  `raw` varchar(200) NOT NULL COMMENT 'as the owner wrote it',
  `normalized` varchar(200) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `saved_reply_triggers_kind_normalized_unique` (`kind`,`normalized`),
  KEY `saved_reply_triggers_saved_reply_id_foreign` (`saved_reply_id`),
  CONSTRAINT `saved_reply_triggers_saved_reply_id_foreign` FOREIGN KEY (`saved_reply_id`) REFERENCES `saved_replies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `seo_meta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `seo_meta` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `seoable_type` varchar(64) NOT NULL,
  `seoable_id` bigint unsigned NOT NULL,
  `title` varchar(191) DEFAULT NULL,
  `title_bn` varchar(191) DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `description_bn` varchar(500) DEFAULT NULL,
  `canonical_url` varchar(2048) DEFAULT NULL,
  `robots` varchar(32) NOT NULL DEFAULT 'index,follow',
  `sitemap_exclude` tinyint(1) NOT NULL DEFAULT '0',
  `og_title` varchar(191) DEFAULT NULL,
  `og_description` varchar(500) DEFAULT NULL,
  `og_title_bn` varchar(191) DEFAULT NULL,
  `og_description_bn` varchar(500) DEFAULT NULL,
  `og_image` varchar(2048) DEFAULT NULL,
  `twitter_card` varchar(32) NOT NULL DEFAULT 'summary_large_image',
  `schema_override` json DEFAULT NULL,
  `focus_keyword` varchar(120) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `seo_meta_seoable_type_seoable_id_unique` (`seoable_type`,`seoable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text,
  `payload` longtext NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settings` (
  `key` varchar(191) NOT NULL,
  `value` json DEFAULT NULL,
  `group` varchar(50) NOT NULL,
  `is_encrypted` tinyint(1) NOT NULL DEFAULT '0',
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`key`),
  KEY `settings_updated_by_foreign` (`updated_by`),
  KEY `settings_group_index` (`group`),
  CONSTRAINT `settings_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `shipment_number_sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `shipment_number_sequences` (
  `year` smallint unsigned NOT NULL COMMENT 'Dhaka calendar year',
  `last_value` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `shipments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `shipments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `provider_id` bigint unsigned NOT NULL,
  `number` varchar(20) NOT NULL,
  `consignment_id` varchar(64) DEFAULT NULL,
  `tracking_code` varchar(32) DEFAULT NULL,
  `tracking_url` varchar(500) DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'pending',
  `provider_status_raw` varchar(64) DEFAULT NULL,
  `courier_location_id` bigint unsigned DEFAULT NULL COMMENT 'courier_locations.id (rule 32), no FK',
  `weight_grams` int unsigned NOT NULL DEFAULT '0',
  `item_count` smallint unsigned NOT NULL DEFAULT '0',
  `cod_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `declared_value` decimal(14,2) NOT NULL DEFAULT '0.00',
  `charge` decimal(14,2) DEFAULT NULL,
  `cod_fee` decimal(14,2) DEFAULT NULL,
  `return_charge` decimal(14,2) DEFAULT NULL,
  `total_cost` decimal(14,2) DEFAULT NULL,
  `cod_collected` decimal(14,2) DEFAULT NULL,
  `pickup_requested_at` timestamp NULL DEFAULT NULL,
  `booked_at` timestamp NULL DEFAULT NULL,
  `dispatched_at` timestamp NULL DEFAULT NULL,
  `picked_up_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `returned_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `delivery_attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `booking_attempts` smallint unsigned NOT NULL DEFAULT '0',
  `last_attempt_at` timestamp NULL DEFAULT NULL,
  `failure_code` varchar(40) DEFAULT NULL,
  `failure_reason` varchar(255) DEFAULT NULL,
  `recipient_signature` varchar(255) DEFAULT NULL,
  `label_path` varchar(255) DEFAULT NULL,
  `booking_payload` json DEFAULT NULL COMMENT 'what was sent, PII-trimmed (rule 20)',
  `booking_response` json DEFAULT NULL,
  `error_message` text,
  `note` varchar(500) DEFAULT NULL,
  `rider_name` varchar(100) DEFAULT NULL,
  `rider_phone` varchar(16) DEFAULT NULL,
  `rider_source` varchar(16) DEFAULT NULL,
  `rider_recorded_at` timestamp NULL DEFAULT NULL,
  `rider_recorded_by` bigint unsigned DEFAULT NULL,
  `requested_by` bigint unsigned DEFAULT NULL,
  `booked_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `shipments_number_unique` (`number`),
  KEY `shipments_requested_by_foreign` (`requested_by`),
  KEY `shipments_booked_by_foreign` (`booked_by`),
  KEY `shipments_order_id_index` (`order_id`),
  KEY `shipments_consignment_id_index` (`consignment_id`),
  KEY `shipments_provider_id_status_index` (`provider_id`,`status`),
  KEY `shipments_status_booked_at_index` (`status`,`booked_at`),
  KEY `shipments_rider_recorded_by_foreign` (`rider_recorded_by`),
  KEY `shipments_courier_location_id_foreign` (`courier_location_id`),
  CONSTRAINT `shipments_booked_by_foreign` FOREIGN KEY (`booked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `shipments_courier_location_id_foreign` FOREIGN KEY (`courier_location_id`) REFERENCES `courier_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `shipments_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `shipments_provider_id_foreign` FOREIGN KEY (`provider_id`) REFERENCES `courier_providers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `shipments_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `shipments_rider_recorded_by_foreign` FOREIGN KEY (`rider_recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `short_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `short_links` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(16) NOT NULL,
  `target` text NOT NULL COMMENT 'encrypted absolute storefront URL',
  `purpose` varchar(32) NOT NULL COMMENT 'ShortLinkPurpose',
  `notification_log_id` bigint unsigned DEFAULT NULL,
  `clicks` int unsigned NOT NULL DEFAULT '0',
  `first_clicked_at` timestamp NULL DEFAULT NULL,
  `last_clicked_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `short_links_code_unique` (`code`),
  KEY `short_links_notification_log_id_foreign` (`notification_log_id`),
  KEY `short_links_purpose_index` (`purpose`),
  KEY `short_links_expires_at_index` (`expires_at`),
  CONSTRAINT `short_links_notification_log_id_foreign` FOREIGN KEY (`notification_log_id`) REFERENCES `notification_logs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `slug_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `slug_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sluggable_type` varchar(64) NOT NULL,
  `sluggable_id` bigint unsigned NOT NULL,
  `old_slug` varchar(191) NOT NULL,
  `new_slug` varchar(191) NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `slug_history_sluggable_type_old_slug_index` (`sluggable_type`,`old_slug`),
  KEY `slug_history_sluggable_type_sluggable_id_index` (`sluggable_type`,`sluggable_id`),
  KEY `slug_history_user_id_foreign` (`user_id`),
  CONSTRAINT `slug_history_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_adjustment_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_adjustment_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `adjustment_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `requested_change` int DEFAULT NULL,
  `counted` int DEFAULT NULL,
  `quantity_before` int NOT NULL,
  `quantity_after` int NOT NULL,
  `unit_cost` decimal(14,4) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_adjustment_items_adjustment_id_variant_id_unique` (`adjustment_id`,`variant_id`),
  KEY `stock_adjustment_items_variant_id_index` (`variant_id`),
  CONSTRAINT `stock_adjustment_items_adjustment_id_foreign` FOREIGN KEY (`adjustment_id`) REFERENCES `stock_adjustments` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_adjustment_items_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_adjustments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_adjustments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `number` varchar(32) DEFAULT NULL,
  `location_id` bigint unsigned NOT NULL,
  `reason` varchar(32) NOT NULL COMMENT 'StockAdjustmentReason',
  `note` varchar(500) DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `decision_note` varchar(500) DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'applied' COMMENT 'StockAdjustmentStatus',
  `requested_units` int unsigned NOT NULL DEFAULT '0',
  `requested_value` decimal(14,2) NOT NULL DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_adjustments_number_unique` (`number`),
  KEY `stock_adjustments_user_id_foreign` (`user_id`),
  KEY `stock_adjustments_approved_by_foreign` (`approved_by`),
  KEY `stock_adjustments_location_id_created_at_index` (`location_id`,`created_at`),
  KEY `stock_adjustments_rejected_by_foreign` (`rejected_by`),
  KEY `stock_adjustments_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `stock_adjustments_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `stock_adjustments_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_adjustments_rejected_by_foreign` FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `stock_adjustments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_levels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_levels` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `variant_id` bigint unsigned NOT NULL,
  `location_id` bigint unsigned NOT NULL,
  `on_hand` int NOT NULL DEFAULT '0',
  `reserved` int NOT NULL DEFAULT '0',
  `incoming` int NOT NULL DEFAULT '0',
  `reorder_point` int NOT NULL DEFAULT '0',
  `reorder_quantity` int NOT NULL DEFAULT '0',
  `avg_cost` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_levels_variant_id_location_id_unique` (`variant_id`,`location_id`),
  KEY `stock_levels_location_id_foreign` (`location_id`),
  KEY `stock_levels_on_hand_index` (`on_hand`),
  CONSTRAINT `stock_levels_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_levels_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_locations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) NOT NULL,
  `name` varchar(120) NOT NULL,
  `name_bn` varchar(160) DEFAULT NULL,
  `description` varchar(160) DEFAULT NULL,
  `description_bn` varchar(200) DEFAULT NULL,
  `type` varchar(16) DEFAULT NULL COMMENT 'warehouse|retail|pickup',
  `division_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `upazila_id` bigint unsigned DEFAULT NULL,
  `area` varchar(160) DEFAULT NULL,
  `address_line` varchar(500) DEFAULT NULL,
  `landmark` varchar(255) DEFAULT NULL,
  `notes` varchar(160) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_locations_code_unique` (`code`),
  KEY `stock_locations_division_id_foreign` (`division_id`),
  KEY `stock_locations_district_id_foreign` (`district_id`),
  KEY `stock_locations_upazila_id_foreign` (`upazila_id`),
  CONSTRAINT `stock_locations_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_locations_division_id_foreign` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_locations_upazila_id_foreign` FOREIGN KEY (`upazila_id`) REFERENCES `upazilas` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_movements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `variant_id` bigint unsigned NOT NULL,
  `location_id` bigint unsigned NOT NULL,
  `type` varchar(32) NOT NULL COMMENT 'StockMovementType',
  `quantity` int NOT NULL COMMENT 'signed',
  `balance_after` int NOT NULL,
  `unit_cost` decimal(14,4) DEFAULT NULL,
  `reference_type` varchar(64) DEFAULT NULL,
  `reference_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stock_movements_location_id_foreign` (`location_id`),
  KEY `stock_movements_user_id_foreign` (`user_id`),
  KEY `stock_movements_variant_id_created_at_index` (`variant_id`,`created_at`),
  KEY `stock_movements_reference_type_reference_id_index` (`reference_type`,`reference_id`),
  KEY `stock_movements_type_created_at_index` (`type`,`created_at`),
  CONSTRAINT `stock_movements_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_movements_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `stock_movements_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_transfer_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_transfer_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `transfer_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  `unit_cost` decimal(14,4) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_transfer_items_transfer_id_variant_id_unique` (`transfer_id`,`variant_id`),
  KEY `stock_transfer_items_variant_id_index` (`variant_id`),
  CONSTRAINT `stock_transfer_items_transfer_id_foreign` FOREIGN KEY (`transfer_id`) REFERENCES `stock_transfers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_transfer_items_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_transfers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_transfers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `number` varchar(32) DEFAULT NULL,
  `from_location_id` bigint unsigned NOT NULL,
  `to_location_id` bigint unsigned NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'completed' COMMENT 'StockTransferStatus',
  `note` varchar(500) DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_transfers_number_unique` (`number`),
  KEY `stock_transfers_user_id_foreign` (`user_id`),
  KEY `stock_transfers_from_location_id_created_at_index` (`from_location_id`,`created_at`),
  KEY `stock_transfers_to_location_id_created_at_index` (`to_location_id`,`created_at`),
  CONSTRAINT `stock_transfers_from_location_id_foreign` FOREIGN KEY (`from_location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_transfers_to_location_id_foreign` FOREIGN KEY (`to_location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_transfers_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supplier_payment_reversals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `supplier_payment_reversals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `supplier_payment_id` bigint unsigned NOT NULL,
  `supplier_id` bigint unsigned NOT NULL,
  `purchase_id` bigint unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `reversed_on` date NOT NULL,
  `reason` varchar(500) NOT NULL,
  `reversed_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `supplier_payment_reversals_supplier_payment_id_unique` (`supplier_payment_id`),
  KEY `supplier_payment_reversals_purchase_id_foreign` (`purchase_id`),
  KEY `supplier_payment_reversals_reversed_by_foreign` (`reversed_by`),
  KEY `supplier_payment_reversals_supplier_id_reversed_on_index` (`supplier_id`,`reversed_on`),
  CONSTRAINT `supplier_payment_reversals_purchase_id_foreign` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `supplier_payment_reversals_reversed_by_foreign` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `supplier_payment_reversals_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `supplier_payment_reversals_supplier_payment_id_foreign` FOREIGN KEY (`supplier_payment_id`) REFERENCES `supplier_payments` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supplier_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `supplier_payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint unsigned NOT NULL,
  `purchase_id` bigint unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `method` varchar(24) NOT NULL COMMENT 'SupplierPaymentMethod',
  `reference` varchar(120) DEFAULT NULL,
  `paid_at` date NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `supplier_payments_purchase_id_foreign` (`purchase_id`),
  KEY `supplier_payments_created_by_foreign` (`created_by`),
  KEY `supplier_payments_supplier_id_paid_at_index` (`supplier_id`,`paid_at`),
  CONSTRAINT `supplier_payments_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `supplier_payments_purchase_id_foreign` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `supplier_payments_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `suppliers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `suppliers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) NOT NULL,
  `contact_person` varchar(120) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `alt_phone` varchar(20) DEFAULT NULL,
  `email` varchar(191) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `tin` varchar(32) DEFAULT NULL,
  `payment_terms_days` smallint unsigned NOT NULL DEFAULT '0',
  `opening_balance` decimal(14,2) NOT NULL DEFAULT '0.00',
  `status` varchar(16) NOT NULL DEFAULT 'active' COMMENT 'SupplierStatus',
  `note` varchar(1000) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `suppliers_district_id_foreign` (`district_id`),
  KEY `suppliers_status_name_index` (`status`,`name`),
  CONSTRAINT `suppliers_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `system_heartbeats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_heartbeats` (
  `key` varchar(64) NOT NULL,
  `last_success_at` timestamp NULL DEFAULT NULL,
  `last_failure_at` timestamp NULL DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL,
  `meta` json DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `testimonials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `testimonials` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `name_bn` varchar(80) DEFAULT NULL,
  `location` varchar(80) DEFAULT NULL,
  `location_bn` varchar(80) DEFAULT NULL,
  `quote` varchar(600) NOT NULL,
  `quote_bn` varchar(600) DEFAULT NULL,
  `rating` tinyint unsigned DEFAULT NULL,
  `media_id` bigint unsigned DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '0',
  `position` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `testimonials_media_id_foreign` (`media_id`),
  KEY `testimonials_is_published_position_index` (`is_published`,`position`),
  CONSTRAINT `testimonials_media_id_foreign` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tracking_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tracking_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` char(36) NOT NULL,
  `event_name` varchar(40) NOT NULL,
  `source` varchar(16) NOT NULL COMMENT 'browser|server',
  `customer_id` bigint unsigned DEFAULT NULL,
  `session_id` varchar(100) DEFAULT NULL,
  `order_id` bigint unsigned DEFAULT NULL,
  `value` decimal(14,2) DEFAULT NULL,
  `currency` char(3) DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `consent_state` json DEFAULT NULL,
  `ga4_status` varchar(24) NOT NULL DEFAULT 'pending',
  `ga4_response` json DEFAULT NULL,
  `ga4_attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `meta_status` varchar(24) NOT NULL DEFAULT 'pending',
  `meta_response` json DEFAULT NULL,
  `meta_attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `occurred_at` timestamp NULL DEFAULT NULL,
  `dispatched_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tracking_events_idempotent` (`event_id`,`event_name`,`source`),
  KEY `tracking_events_customer_id_foreign` (`customer_id`),
  KEY `tracking_events_order_id_foreign` (`order_id`),
  KEY `tracking_events_event_name_created_at_index` (`event_name`,`created_at`),
  KEY `tracking_events_created_at_index` (`created_at`),
  CONSTRAINT `tracking_events_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tracking_events_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `upazilas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `upazilas` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `district_id` bigint unsigned NOT NULL,
  `name` varchar(64) NOT NULL,
  `name_bn` varchar(128) NOT NULL,
  `pcode` varchar(16) DEFAULT NULL,
  `is_inside_dhaka_metro` tinyint(1) NOT NULL DEFAULT '0',
  `is_dhaka_subcity` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `upazilas_district_id_name_unique` (`district_id`,`name`),
  UNIQUE KEY `upazilas_pcode_unique` (`pcode`),
  KEY `upazilas_is_inside_dhaka_metro_index` (`is_inside_dhaka_metro`),
  KEY `upazilas_is_dhaka_subcity_index` (`is_dhaka_subcity`),
  CONSTRAINT `upazilas_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `avatar_path` varchar(255) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `two_factor_secret` text,
  `two_factor_recovery_codes` text,
  `two_factor_confirmed_at` timestamp NULL DEFAULT NULL,
  `two_factor_last_used_step` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `remember_token` varchar(100) DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `variant_attribute_values`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `variant_attribute_values` (
  `variant_id` bigint unsigned NOT NULL,
  `attribute_id` bigint unsigned NOT NULL,
  `attribute_value_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`variant_id`,`attribute_id`),
  KEY `variant_attribute_values_attribute_id_foreign` (`attribute_id`),
  KEY `variant_attribute_values_attribute_value_id_index` (`attribute_value_id`),
  CONSTRAINT `variant_attribute_values_attribute_id_foreign` FOREIGN KEY (`attribute_id`) REFERENCES `product_attributes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `variant_attribute_values_attribute_value_id_foreign` FOREIGN KEY (`attribute_value_id`) REFERENCES `product_attribute_values` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `variant_attribute_values_variant_id_foreign` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `video_lengths`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `video_lengths` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `url_hash` char(64) NOT NULL,
  `url` varchar(2048) NOT NULL,
  `provider` varchar(16) NOT NULL,
  `seconds` int unsigned DEFAULT NULL,
  `status` varchar(16) NOT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `checked_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `video_lengths_url_hash_unique` (`url_hash`),
  KEY `video_lengths_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `webhook_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `webhook_receipts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(32) NOT NULL,
  `external_event_id` varchar(191) NOT NULL,
  `signature_valid` tinyint(1) NOT NULL DEFAULT '0',
  `payload` json NOT NULL,
  `headers` json DEFAULT NULL,
  `source` varchar(16) NOT NULL DEFAULT 'webhook' COMMENT 'webhook|return',
  `processed_at` timestamp NULL DEFAULT NULL,
  `result` varchar(32) DEFAULT NULL,
  `error` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `webhook_receipts_provider_external_event_id_unique` (`provider`,`external_event_id`),
  KEY `webhook_receipts_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wishlist_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wishlist_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wishlist_items_customer_id_product_id_unique` (`customer_id`,`product_id`),
  KEY `wishlist_items_product_id_index` (`product_id`),
  CONSTRAINT `wishlist_items_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `wishlist_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (1,'0001_01_01_000000_create_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (2,'0001_01_01_000001_create_cache_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (3,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (4,'2026_11_11_100000_add_staff_columns_to_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (5,'2026_11_11_100100_create_permission_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (6,'2026_11_11_100200_create_activity_log_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (7,'2026_11_11_100300_create_settings_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (8,'2026_11_11_100400_create_audit_sensitive_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (9,'2026_11_11_105000_create_personal_access_tokens_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (10,'2026_11_11_110000_create_divisions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (11,'2026_11_11_110100_create_districts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (12,'2026_11_11_110200_create_upazilas_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (13,'2026_11_11_120000_create_brands_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (14,'2026_11_12_100000_create_categories_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (15,'2026_11_12_100100_create_product_attributes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (16,'2026_11_12_100200_create_product_attribute_values_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (17,'2026_11_12_110000_create_products_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (18,'2026_11_12_110100_create_product_variants_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (19,'2026_11_12_110200_create_variant_attribute_values_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (20,'2026_11_12_110300_create_category_product_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (21,'2026_11_12_110400_create_product_images_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (22,'2026_11_12_110500_create_product_relations_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (23,'2026_11_12_620000_create_notification_templates_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (24,'2026_11_12_620100_create_notification_logs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (25,'2026_11_12_620200_create_notification_preferences_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (26,'2026_11_12_620300_seed_default_notification_templates',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (27,'2026_11_12_640000_create_product_imports_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (28,'2026_11_12_640100_create_product_import_errors_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (29,'2026_11_13_100000_add_dimensions_to_product_images_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (30,'2026_11_13_100100_add_processing_columns_to_product_images_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (31,'2026_11_14_200000_create_stock_locations_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (32,'2026_11_14_200100_create_stock_levels_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (33,'2026_11_14_200200_create_stock_movements_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (34,'2026_11_14_200300_create_courier_providers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (35,'2026_11_15_100000_create_coupons_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (36,'2026_11_15_100100_create_coupon_usages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (37,'2026_11_15_100200_create_promotions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (38,'2026_11_15_100300_create_carts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (39,'2026_11_15_100400_create_cart_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (40,'2026_11_15_200000_create_customers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (41,'2026_11_15_200100_create_addresses_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (42,'2026_11_15_200200_create_order_number_sequences_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (43,'2026_11_15_200300_create_orders_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (44,'2026_11_15_200400_create_order_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (45,'2026_11_15_200500_create_order_events_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (46,'2026_11_15_200600_create_order_financials_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (47,'2026_11_15_200700_create_payments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (48,'2026_11_15_200800_create_refunds_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (49,'2026_11_15_200900_create_refund_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (50,'2026_11_15_300000_create_stock_adjustments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (51,'2026_11_15_300100_create_stock_adjustment_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (52,'2026_11_16_300000_create_order_notes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (53,'2026_11_16_400000_add_sales_channels_to_products_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (54,'2026_11_16_400100_add_vat_rate_to_products_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (55,'2026_11_16_400200_add_bsti_compliance_to_products_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (56,'2026_11_16_400300_create_seo_meta_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (57,'2026_11_16_400400_create_slug_history_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (58,'2026_11_17_100000_create_media_folders_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (59,'2026_11_17_100100_create_media_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (60,'2026_11_17_100200_add_media_id_to_product_images_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (61,'2026_11_17_100300_backfill_media_for_product_images',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (62,'2026_11_18_100040_add_description_to_stock_locations_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (63,'2026_11_18_610000_create_customer_otps_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (64,'2026_11_18_610100_create_wishlist_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (65,'2026_11_18_640200_create_reviews_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (66,'2026_11_20_100000_create_suppliers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (67,'2026_11_20_100100_create_purchases_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (68,'2026_11_20_100200_create_purchase_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (69,'2026_11_20_100300_create_purchase_receipts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (70,'2026_11_20_100400_create_purchase_receipt_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (71,'2026_11_20_100500_create_supplier_payments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (72,'2026_11_20_100600_add_closing_to_purchases_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (73,'2026_11_20_100700_add_third_party_costs_to_purchase_receipts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (74,'2026_11_20_200000_add_approval_to_stock_adjustments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (75,'2026_11_20_200100_add_requested_change_to_stock_adjustment_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (76,'2026_11_20_200200_create_stock_transfers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (77,'2026_11_20_200300_create_stock_transfer_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (78,'2026_11_20_200400_create_inventory_alerts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (79,'2026_11_20_300000_create_expense_categories_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (80,'2026_11_20_300100_create_financial_transactions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (81,'2026_11_20_300200_create_manual_cod_receipts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (82,'2026_11_20_300300_create_expenses_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (83,'2026_11_20_300400_create_daily_financial_summaries_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (84,'2026_11_20_500000_create_order_returns_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (85,'2026_11_20_500100_create_order_return_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (86,'2026_11_20_500200_add_shipping_amount_to_refunds_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (87,'2026_11_20_600000_create_payment_gateways_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (88,'2026_11_20_600100_create_webhook_receipts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (89,'2026_11_20_600200_add_expiry_and_review_to_payments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (90,'2026_11_20_700100_add_recommendation_source_to_cart_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (91,'2026_11_21_100000_add_capitalised_to_expense_categories_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (92,'2026_11_25_100000_create_shipment_number_sequences_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (93,'2026_11_25_100100_create_shipments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (94,'2026_11_25_200000_create_courier_locations_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (95,'2026_11_25_300000_create_courier_fraud_lookups_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (96,'2026_11_25_400000_add_edit_timestamps_to_courier_providers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (97,'2026_11_25_500000_create_courier_tracking_events_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (98,'2026_11_25_600000_create_customer_risk_profiles_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (99,'2026_11_25_600100_create_risk_verification_calls_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (100,'2026_11_25_600200_create_courier_settlements_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (101,'2026_11_25_600300_create_courier_settlement_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (102,'2026_11_28_100000_create_cms_blocks_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (103,'2026_11_28_100100_create_cms_layout_versions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (104,'2026_11_28_200000_create_cms_pages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (105,'2026_11_28_200100_create_menus_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (106,'2026_11_28_200200_create_menu_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (107,'2026_11_28_200300_create_banners_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (108,'2026_11_28_200400_create_testimonials_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (109,'2026_11_28_300000_create_blog_authors_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (110,'2026_11_28_300100_create_blog_categories_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (111,'2026_11_28_300200_create_blog_tags_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (112,'2026_11_28_300300_create_blog_posts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (113,'2026_11_28_300400_create_blog_post_tag_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (114,'2026_11_28_300500_create_blog_post_sections_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (115,'2026_11_28_300600_create_blog_post_products_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (116,'2026_11_28_400100_add_bangla_og_columns_to_seo_meta_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (117,'2026_11_28_400200_create_redirects_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (118,'2026_11_28_500000_add_engine_columns_to_promotions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (119,'2026_11_28_500100_create_flash_sale_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (120,'2026_11_28_500200_create_promotion_usages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (121,'2026_11_28_500300_add_recovery_contact_to_carts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (122,'2026_11_28_500400_create_cart_recoveries_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (123,'2026_11_28_500500_seed_cart_recovery_notification_template',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (124,'2026_11_28_500600_add_batch_to_coupons_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (125,'2026_11_28_600000_add_rider_to_shipments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (126,'2026_11_28_600100_sync_out_for_delivery_no_rider_templates',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (127,'2026_11_28_700000_add_library_columns_to_notification_templates_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (128,'2026_11_28_700100_create_notification_template_versions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (129,'2026_11_29_100000_create_tracking_events_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (130,'2026_11_29_100100_create_order_tracking_contexts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (131,'2026_11_30_100000_add_placed_at_index_to_orders_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (132,'2026_11_30_200000_create_customer_notes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (133,'2026_11_30_300000_create_report_schedules_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (134,'2026_11_30_300100_create_report_schedule_recipients_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (135,'2026_11_30_300200_create_report_schedule_runs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (136,'2026_11_30_400000_create_invoice_number_sequences_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (137,'2026_11_30_400100_create_invoices_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (138,'2026_11_30_400200_create_customer_message_consents_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (139,'2026_11_30_400300_create_automation_sends_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (140,'2026_11_30_400400_sync_review_and_birthday_templates',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (141,'2026_11_30_500000_create_cms_block_media_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (142,'2026_12_01_300000_create_credit_notes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (143,'2026_12_02_100000_add_supplementary_columns_to_invoices_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (144,'2026_12_02_100100_drop_invoices_type_order_unique',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (145,'2026_12_02_200000_create_customer_children_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (146,'2026_12_02_200100_add_confirmation_to_customer_message_consents_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (147,'2026_12_02_200200_add_customer_id_to_coupons_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (148,'2026_12_02_200300_add_coupon_id_to_automation_sends_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (149,'2026_12_02_200400_update_birthday_reminder_templates',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (150,'2026_12_03_300000_add_report_covering_index_to_financial_transactions',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (151,'2026_12_03_300100_add_issued_at_index_to_invoices',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (152,'2026_12_03_600000_add_amount_in_words_bn_to_invoices_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (153,'2026_12_03_600100_add_amount_in_words_bn_to_credit_notes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (154,'2026_12_03_600200_create_report_schedule_run_deliveries_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (155,'2026_12_03_600300_add_resend_columns_to_report_schedule_runs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (156,'2026_12_04_200000_create_system_heartbeats_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (157,'2026_12_04_200100_create_monitoring_alerts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (158,'2026_12_05_100000_add_two_factor_columns_to_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (159,'2026_12_06_300000_add_profile_columns_to_stock_locations_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (160,'2026_12_06_310000_create_capital_holders_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (161,'2026_12_06_310100_create_capital_entries_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (162,'2026_12_06_310200_add_owner_capital_to_daily_financial_summaries_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (163,'2026_12_06_310300_add_role_to_capital_holders_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (164,'2026_12_07_400000_create_inbox_conversations_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (165,'2026_12_07_400100_create_inbox_messages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (166,'2026_12_07_400200_create_inbox_webhook_receipts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (167,'2026_12_07_710000_create_pos_sessions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (168,'2026_12_07_710100_create_pos_sales_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (169,'2026_12_07_710200_create_pos_held_sales_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (170,'2026_12_07_710300_add_pos_receipt_to_daily_financial_summaries_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (171,'2026_12_07_710400_add_due_amount_to_pos_sales_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (172,'2026_12_07_710500_create_pos_due_collections_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (173,'2026_12_07_710600_create_pos_due_collection_allocations_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (174,'2026_12_07_710700_add_discarded_to_pos_held_sales_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (175,'2026_12_07_710800_add_customer_name_to_pos_held_sales_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (176,'2026_12_07_710900_add_manual_discount_to_orders_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (177,'2026_12_07_711000_add_discount_to_pos_sales_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (178,'2026_12_07_720000_build_page_layouts_from_content',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (179,'2026_12_07_730000_add_delivery_status_to_notification_logs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (180,'2026_12_07_760000_create_barcode_sequences_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (181,'2026_12_08_100000_create_ad_spends_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (182,'2026_12_09_100000_create_ai_requests_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (183,'2026_12_09_210000_create_ai_briefs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (184,'2026_12_09_210100_create_ai_brief_actions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (185,'2026_12_10_100000_add_avatar_path_to_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (186,'2026_12_11_100000_add_paystation_payment_gateway',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (187,'2026_12_12_100000_add_password_to_customers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (188,'2026_12_13_100000_add_tagline_to_categories_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (189,'2026_12_13_100100_add_image_media_id_to_categories_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (190,'2026_12_14_100000_create_video_lengths_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (191,'2026_12_15_100000_rename_brand_in_notification_templates',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (192,'2026_12_16_200000_create_recommendation_events_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (193,'2026_12_16_200100_create_product_copurchases_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (194,'2026_12_17_100000_add_bkash_payment_gateway',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (195,'2026_12_18_100000_add_ai_auto_reply_to_inbox_conversations',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (196,'2026_12_18_100100_create_inbox_knowledge_entries_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (197,'2026_12_19_200000_create_loyalty_transactions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (198,'2026_12_19_200100_create_loyalty_accounts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (199,'2026_12_19_300000_create_retargeting_campaigns_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (200,'2026_12_19_300100_create_retargeting_sends_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (201,'2026_12_20_100000_create_live_chat_sessions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (202,'2026_12_21_100000_create_saved_replies_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (203,'2026_12_21_100100_create_saved_reply_messages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (204,'2026_12_21_100200_add_auto_send_to_saved_replies_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (205,'2026_12_21_100300_create_saved_reply_triggers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (206,'2026_12_22_100000_create_inbox_unanswered_questions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (207,'2026_12_22_200000_add_not_customer_to_inbox_conversations',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (208,'2026_12_22_300000_create_inbox_follow_ups_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (209,'2026_12_22_400000_add_created_at_index_to_inbox_messages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (210,'2026_12_23_100000_create_inbox_posts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (211,'2026_12_23_100100_create_inbox_comments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (212,'2026_12_23_100200_add_comment_answers_to_saved_replies_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (213,'2026_12_23_300000_create_inbox_broadcasts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (214,'2026_12_23_300100_create_inbox_broadcast_recipients_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (215,'2026_12_23_300200_add_last_inbound_at_index_to_inbox_conversations',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (216,'2026_12_23_300300_add_broadcasts_opted_out_at_to_inbox_conversations',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (217,'2026_12_24_100000_create_inbox_media_files_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (218,'2026_12_24_100100_add_media_to_saved_reply_messages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (219,'2026_12_24_300000_create_supplier_payment_reversals_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (220,'2026_12_25_100000_create_guest_wishlists_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (221,'2026_12_25_100100_create_guest_wishlist_items_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (222,'2026_12_25_200000_create_inbox_inbound_media_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (223,'2026_12_25_300000_add_gateway_checked_at_to_refunds_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (224,'2026_12_25_400000_create_short_links_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (225,'2026_12_26_100000_add_carrybee_courier_provider',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (226,'2026_12_26_200000_add_redx_courier_provider',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (227,'2026_12_27_100000_create_cart_follow_ups_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (228,'2026_12_28_100000_create_messenger_templates_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (229,'2026_12_28_110000_add_platform_to_inbox_posts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (230,'2026_12_29_100000_create_fraud_check_accounts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (231,'2026_12_29_110000_create_fraud_check_lookups_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (232,'2026_12_30_100000_add_labour_cost_to_purchase_receipts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (233,'2026_12_30_200000_add_purchase_receipt_id_to_expenses_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (234,'2026_12_30_200100_backfill_expense_purchase_receipt_ids',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (235,'2026_12_30_300000_fix_rebranded_notification_template_copy',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (236,'2026_12_30_300100_drop_redundant_occurred_on_type_index_from_financial_transactions',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (237,'2026_12_30_300200_drop_redundant_event_id_index_from_tracking_events',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (238,'2026_12_30_300300_add_lifecycle_indexes_to_orders_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (239,'2026_12_30_300400_add_created_at_index_to_customers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (240,'2026_12_30_300500_add_occurred_at_index_to_recommendation_events_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (241,'2026_12_30_400000_add_foreign_keys_to_coupon_usages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (242,'2026_12_30_401000_add_foreign_keys_to_promotion_usages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (243,'2026_12_30_402000_add_foreign_keys_to_carts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (244,'2026_12_30_403000_add_foreign_keys_to_cart_recoveries_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (245,'2026_12_30_404000_add_foreign_keys_to_automation_sends_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (246,'2026_12_30_405000_add_foreign_keys_to_notification_preferences_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (247,'2026_12_30_406000_add_foreign_keys_to_customers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (248,'2026_12_30_407000_add_foreign_keys_to_shipments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (249,'2026_12_30_408000_add_foreign_keys_to_invoices_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (250,'2026_12_30_409000_add_foreign_keys_to_slug_history_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (251,'2026_12_30_410000_add_foreign_keys_to_expenses_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (252,'2026_12_30_411000_add_foreign_keys_to_retargeting_sends_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (253,'2026_12_30_412000_add_foreign_keys_to_retargeting_campaigns_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (254,'2026_12_30_413000_add_foreign_keys_to_inbox_unanswered_questions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (255,'2026_12_30_500000_add_order_id_to_financial_transactions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (256,'2026_12_30_500100_backfill_financial_transactions_order_id',1);

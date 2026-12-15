-- 通知設定 (per-user notification settings) and 重要 / 他部署 flags.
-- The app also creates these on first use (NotificationPreferences::ensureSchema); this file is for
-- running the change by hand on a server first.

CREATE TABLE IF NOT EXISTS `notification_user_settings` (
    `user_id` VARCHAR(64) NOT NULL,
    `event_group` VARCHAR(32) NOT NULL,
    `enabled` TINYINT(1) NULL DEFAULT NULL COMMENT 'NULL = default (on), 0 = off',
    `important` TINYINT(1) NULL DEFAULT NULL COMMENT 'NULL = group default, 0/1 = user choice',
    `updated_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`user_id`, `event_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `notification_user`
    ADD COLUMN `is_important` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '重要 for this recipient',
    ADD INDEX `idx_nu_user_read` (`user_id`, `is_read`, `notification_id`);

ALTER TABLE `notification`
    ADD COLUMN `source_department_id` INT NULL DEFAULT NULL COMMENT 'department the notification is about';

-- 部署設定: ゲスト member of a department (not counted as 自部署). Replace groupware_ with your DB_PREFIX.
ALTER TABLE `groupware_user_department`
    ADD COLUMN `is_guest` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'ゲスト (1 = 自部署ではない)' AFTER `department_id`;

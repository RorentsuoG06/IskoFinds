USE db_pupmarket;

SET @parent_comment_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'marketplace_comments'
      AND column_name = 'parent_comment_id'
);

SET @parent_comment_column_migration = IF(
    @parent_comment_column_exists = 0,
    'ALTER TABLE marketplace_comments
        ADD COLUMN parent_comment_id BIGINT UNSIGNED NULL AFTER listing_id',
    'SELECT 1'
);

PREPARE add_parent_comment_column FROM @parent_comment_column_migration;
EXECUTE add_parent_comment_column;
DEALLOCATE PREPARE add_parent_comment_column;

SET @parent_comment_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'marketplace_comments'
      AND index_name = 'idx_marketplace_comments_parent'
);

SET @parent_comment_index_migration = IF(
    @parent_comment_index_exists = 0,
    'ALTER TABLE marketplace_comments
        ADD INDEX idx_marketplace_comments_parent (listing_id, parent_comment_id, created_at)',
    'SELECT 1'
);

PREPARE add_parent_comment_index FROM @parent_comment_index_migration;
EXECUTE add_parent_comment_index;
DEALLOCATE PREPARE add_parent_comment_index;

SET @parent_comment_foreign_key_exists = (
    SELECT COUNT(*)
    FROM information_schema.key_column_usage
    WHERE table_schema = DATABASE()
      AND table_name = 'marketplace_comments'
      AND column_name = 'parent_comment_id'
      AND referenced_table_name = 'marketplace_comments'
);

SET @parent_comment_foreign_key_migration = IF(
    @parent_comment_foreign_key_exists = 0,
    'ALTER TABLE marketplace_comments
        ADD CONSTRAINT fk_marketplace_comments_parent
        FOREIGN KEY (parent_comment_id)
        REFERENCES marketplace_comments(comment_id) ON DELETE CASCADE',
    'SELECT 1'
);

PREPARE add_parent_comment_foreign_key FROM @parent_comment_foreign_key_migration;
EXECUTE add_parent_comment_foreign_key;
DEALLOCATE PREPARE add_parent_comment_foreign_key;

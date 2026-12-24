-- Only for an unused migration. Never remove existing decisions.
SET @empty_operations = NOT EXISTS(SELECT 1 FROM customer_removals)
    AND NOT EXISTS(SELECT 1 FROM order_reviews) AND NOT EXISTS(SELECT 1 FROM withdrawals)
    AND NOT EXISTS(SELECT 1 FROM swap_consents);
SET @undo = IF(@empty_operations,'DROP VIEW active_clients','SELECT "Rollback blocked: decisions exist" AS warning');
PREPARE undo_stmt FROM @undo;
EXECUTE undo_stmt;
DEALLOCATE PREPARE undo_stmt;
SET @undo = IF(@empty_operations,'DROP TABLE swap_consents, withdrawals, order_reviews, customer_removals','SELECT "History preserved" AS warning');
PREPARE undo_stmt FROM @undo;
EXECUTE undo_stmt;
DEALLOCATE PREPARE undo_stmt;

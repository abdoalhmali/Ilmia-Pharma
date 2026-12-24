-- Never invent a partner or remove a request to revert the constraint.
-- Pause writes first. A blocked rollback leaves the nullable schema intact.
SET @restore_swap_constraint = IF(
    EXISTS(SELECT 1 FROM swaps WHERE second_id IS NULL),
    'SELECT ''Rollback blocked: unpaired requests must be preserved'' AS warning',
    'ALTER TABLE swaps MODIFY COLUMN second_id INT NOT NULL'
);
PREPARE restore_swaps FROM @restore_swap_constraint;
EXECUTE restore_swaps;
DEALLOCATE PREPARE restore_swaps;

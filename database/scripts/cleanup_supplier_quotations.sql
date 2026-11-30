-- Clears supplier quotations and their links to takeoffs.
-- Takeoffs, openings, and products stay. Quote approval on an opening is removed.

START TRANSACTION;

UPDATE takeoff_opening_inclusions
SET supplier_quotation_id = NULL,
    supplier_name = NULL,
    inclusion = 'pending',
    confirmed_at = NULL,
    confirmed_by = NULL
WHERE supplier_quotation_id IS NOT NULL;

DELETE FROM supplier_quotations;

COMMIT;

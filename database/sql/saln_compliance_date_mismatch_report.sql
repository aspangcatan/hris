-- =====================================================================
-- SALN compliance date mismatch report  (READ-ONLY - SELECTs only)
--
-- Finds SALN rows whose compliance_for does not exactly match a
-- saln_declarant row (same user + same date).
--
-- Bucket per row:
--   year_match_1    - no exact date match, but the user has exactly one
--                     SALN date in that year (safe to auto-link)
--   year_match_many - no exact date match, several SALN dates that year
--   orphan          - user has no SALN header in that year at all
--   null_date       - compliance_for is NULL
--
-- Run in the hris database (needs read access to tdh_user.users).
-- MySQL 8.0+ (uses WITH / CTE).
-- =====================================================================


-- ---------------------------------------------------------------------
-- 1) USER SUMMARY: one line per user that has at least one mismatch
-- ---------------------------------------------------------------------
WITH child_rows AS (
              SELECT 'saln_spouse'                tbl, id, user_id, compliance_for FROM saln_spouse
    UNION ALL SELECT 'saln_children',                  id, user_id, compliance_for FROM saln_children
    UNION ALL SELECT 'marriages',                      id, userid,  compliance_for FROM marriages
    UNION ALL SELECT 'real_properties',                id, user_id, compliance_for FROM real_properties
    UNION ALL SELECT 'personal_properties',            id, user_id, compliance_for FROM personal_properties
    UNION ALL SELECT 'liabilities',                    id, user_id, compliance_for FROM liabilities
    UNION ALL SELECT 'business_interests',             id, user_id, compliance_for FROM business_interests
    UNION ALL SELECT 'government_relatives',           id, user_id, compliance_for FROM government_relatives
    UNION ALL SELECT 'spouse_real_properties',         id, user_id, compliance_for FROM spouse_real_properties
    UNION ALL SELECT 'spouse_personal_properties',     id, user_id, compliance_for FROM spouse_personal_properties
    UNION ALL SELECT 'spouse_liabilities',             id, user_id, compliance_for FROM spouse_liabilities
    UNION ALL SELECT 'spouse_business_interests',      id, user_id, compliance_for FROM spouse_business_interests
),
saln_dates AS (
    SELECT DISTINCT user_id, compliance_for
    FROM saln_declarant
    WHERE compliance_for IS NOT NULL
),
saln_years AS (
    SELECT user_id, YEAR(compliance_for) yr,
           COUNT(DISTINCT compliance_for) n_dates,
           MIN(id)             declarant_id,
           MIN(compliance_for) saln_date
    FROM saln_declarant
    WHERE compliance_for IS NOT NULL
    GROUP BY user_id, YEAR(compliance_for)
),
classified AS (
    SELECT c.tbl, c.id row_id, c.user_id, c.compliance_for row_date,
           CASE
               WHEN c.compliance_for IS NULL THEN 'null_date'
               WHEN y.n_dates = 1 THEN 'year_match_1'
               WHEN y.n_dates > 1 THEN 'year_match_many'
               ELSE 'orphan'
           END bucket,
           IF(y.n_dates = 1, y.declarant_id, NULL) suggested_declarant_id,
           IF(y.n_dates = 1, y.saln_date,    NULL) suggested_saln_date
    FROM child_rows c
    LEFT JOIN saln_dates sd
           ON sd.user_id = c.user_id AND sd.compliance_for = c.compliance_for
    LEFT JOIN saln_years y
           ON y.user_id = c.user_id AND y.yr = YEAR(c.compliance_for)
    WHERE sd.user_id IS NULL
)
SELECT k.user_id,
       u.username,
       CONCAT_WS(' ', u.fname, u.lname)                     employee,
       (SELECT GROUP_CONCAT(CONCAT(d.id, '@', d.compliance_for) ORDER BY d.compliance_for)
          FROM saln_declarant d WHERE d.user_id = k.user_id) user_salns,
       COUNT(*)                                              mismatched_rows,
       SUM(k.bucket = 'year_match_1')                        year_match_1,
       SUM(k.bucket = 'year_match_many')                     year_match_many,
       SUM(k.bucket = 'orphan')                              orphan,
       SUM(k.bucket = 'null_date')                           null_date,
       GROUP_CONCAT(DISTINCT k.tbl ORDER BY k.tbl)           tables_affected,
       GROUP_CONCAT(DISTINCT k.row_date ORDER BY k.row_date) mismatched_dates
FROM classified k
LEFT JOIN tdh_user.users u ON u.id = k.user_id
GROUP BY k.user_id, u.username, u.fname, u.lname
ORDER BY (SUM(k.bucket IN ('orphan','year_match_many','null_date')) > 0) DESC,
         u.username;


-- ---------------------------------------------------------------------
-- 2) ROW DETAIL: every mismatched row (filter with the commented line)
-- ---------------------------------------------------------------------
WITH child_rows AS (
              SELECT 'saln_spouse'                tbl, id, user_id, compliance_for FROM saln_spouse
    UNION ALL SELECT 'saln_children',                  id, user_id, compliance_for FROM saln_children
    UNION ALL SELECT 'marriages',                      id, userid,  compliance_for FROM marriages
    UNION ALL SELECT 'real_properties',                id, user_id, compliance_for FROM real_properties
    UNION ALL SELECT 'personal_properties',            id, user_id, compliance_for FROM personal_properties
    UNION ALL SELECT 'liabilities',                    id, user_id, compliance_for FROM liabilities
    UNION ALL SELECT 'business_interests',             id, user_id, compliance_for FROM business_interests
    UNION ALL SELECT 'government_relatives',           id, user_id, compliance_for FROM government_relatives
    UNION ALL SELECT 'spouse_real_properties',         id, user_id, compliance_for FROM spouse_real_properties
    UNION ALL SELECT 'spouse_personal_properties',     id, user_id, compliance_for FROM spouse_personal_properties
    UNION ALL SELECT 'spouse_liabilities',             id, user_id, compliance_for FROM spouse_liabilities
    UNION ALL SELECT 'spouse_business_interests',      id, user_id, compliance_for FROM spouse_business_interests
),
saln_dates AS (
    SELECT DISTINCT user_id, compliance_for
    FROM saln_declarant
    WHERE compliance_for IS NOT NULL
),
saln_years AS (
    SELECT user_id, YEAR(compliance_for) yr,
           COUNT(DISTINCT compliance_for) n_dates,
           MIN(id)             declarant_id,
           MIN(compliance_for) saln_date
    FROM saln_declarant
    WHERE compliance_for IS NOT NULL
    GROUP BY user_id, YEAR(compliance_for)
)
SELECT c.user_id,
       u.username,
       c.tbl,
       c.id                 row_id,
       c.compliance_for     row_date,
       CASE
           WHEN c.compliance_for IS NULL THEN 'null_date'
           WHEN y.n_dates = 1 THEN 'year_match_1'
           WHEN y.n_dates > 1 THEN 'year_match_many'
           ELSE 'orphan'
       END                  bucket,
       IF(y.n_dates = 1, y.declarant_id, NULL) suggested_declarant_id,
       IF(y.n_dates = 1, y.saln_date,    NULL) suggested_saln_date
FROM child_rows c
LEFT JOIN saln_dates sd       ON sd.user_id = c.user_id AND sd.compliance_for = c.compliance_for
LEFT JOIN saln_years y        ON y.user_id = c.user_id AND y.yr = YEAR(c.compliance_for)
LEFT JOIN tdh_user.users u    ON u.id = c.user_id
WHERE sd.user_id IS NULL
  -- AND u.username = 'jepoy'
ORDER BY u.username, c.tbl, c.id;


-- ---------------------------------------------------------------------
-- 3) DUPLICATE SALN HEADERS: same user + same compliance date
-- ---------------------------------------------------------------------
SELECT d.user_id,
       u.username,
       d.compliance_for,
       COUNT(*)                                    copies,
       GROUP_CONCAT(d.id ORDER BY d.id)            declarant_ids,
       GROUP_CONCAT(IFNULL(d.compliance_type, '-') ORDER BY d.id) compliance_types,
       GROUP_CONCAT(IFNULL(d.filing_type, '-')     ORDER BY d.id) filing_types
FROM saln_declarant d
LEFT JOIN tdh_user.users u ON u.id = d.user_id
GROUP BY d.user_id, u.username, d.compliance_for
HAVING COUNT(*) > 1
ORDER BY u.username;

SELECT * FROM b4bc_members.b4b_members where member_id=10;


delete from b4b_members where member_id >=11;

SELECT phone_number, COUNT(*) AS cnt
FROM b4b_members
WHERE phone_number IS NOT NULL
  AND phone_number <> ''
GROUP BY phone_number
HAVING COUNT(*) > 1;

SELECT m.*
FROM b4b_members m
JOIN (
    SELECT phone_number
    FROM b4b_members
    WHERE phone_number IS NOT NULL
      AND phone_number <> ''
    GROUP BY phone_number
    HAVING COUNT(*) > 1
) dup ON m.phone_number = dup.phone_number
ORDER BY m.phone_number, m.member_name;


ALTER TABLE b4b_members 
ADD COLUMN `member_status` TINYINT(1) NOT NULL DEFAULT 0 AFTER company_logo;


ALTER TABLE b4b_members 
ADD COLUMN `member_zone` VARCHAR(25) DEFAULT '' AFTER member_status;

-- Step 1: Drop the UNIQUE constraint
ALTER TABLE b4b_members DROP INDEX `member_registered_id_UNIQUE`;

-- Step 2: Make member_registered_id nullable temporarily
ALTER TABLE b4b_members 
MODIFY COLUMN `member_registered_id` VARCHAR(15) NULL;

-- Step 3: Create BEFORE INSERT trigger to auto-generate B4BC-XXXXX
DELIMITER //
CREATE TRIGGER `tr_b4b_members_before_insert` 
BEFORE INSERT ON `b4b_members` 
FOR EACH ROW 
BEGIN
    IF NEW.member_registered_id IS NULL OR NEW.member_registered_id = '' THEN
        SET NEW.member_registered_id = CONCAT('B4BC-', LPAD(NEW.member_id, 5, '0'));
    END IF;
END//
DELIMITER ;

-- Step 4: Add UNIQUE constraint back
ALTER TABLE b4b_members 
ADD UNIQUE KEY `member_registered_id_UNIQUE` (`member_registered_id`);

SET @curr_phone := '';
SET @n := 0;

UPDATE b4b_members AS t
JOIN (
    SELECT member_id,
           phone_number,
           CASE
             WHEN @curr_phone = phone_number THEN @n := @n + 1
             ELSE @n := 1
           END AS rn,
           @curr_phone := phone_number
    FROM b4b_members
    WHERE phone_number IS NOT NULL AND phone_number <> ''
    ORDER BY phone_number, member_id
) AS x
  ON t.member_id = x.member_id
SET t.phone_number = CASE
    WHEN x.rn = 1 THEN x.phone_number                 -- keep first as-is
    ELSE CONCAT(x.phone_number, '-', x.rn - 1)        -- add -1, -2, ...
END;

UPDATE b4b_members
SET member_registered_id = CONCAT('B4BC-', LPAD(member_id, 5, '0'));


ALTER TABLE b4b_members
  MODIFY photo_url   VARCHAR(255) DEFAULT 'uploads/10_profile_photo_1766063605.jpg',
  MODIFY company_logo VARCHAR(255) DEFAULT 'uploads/10_company_logo_1766063582.png';
  
UPDATE b4b_members
SET photo_url = 'uploads/10_profile_photo_1766063605.jpg'
WHERE (photo_url IS NULL OR photo_url = '');

UPDATE b4b_members
SET company_logo = 'uploads/10_company_logo_1766063582.png'
WHERE (company_logo IS NULL OR company_logo = '');

TRUNCATE TABLE b4b_members;

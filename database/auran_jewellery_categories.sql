-- AURAN JEWELLERY CATEGORY & COLLECTION STRUCTURE
-- Intended to run AFTER importing the Auran Jewellery demo catalogue seed.
-- Existing product/category/order rows are not deleted.

START TRANSACTION;

-- Preserve the original demo category IDs (19-23) used by the 12 jewellery products.
UPDATE `category` SET `name`='Necklaces & Chains', `status`='1', `home_cat`='1', `seq_no`=1 WHERE `id`=19;
UPDATE `category` SET `name`='Earrings', `status`='1', `home_cat`='1', `seq_no`=2 WHERE `id`=20;
UPDATE `category` SET `name`='Rings', `status`='1', `home_cat`='1', `seq_no`=3 WHERE `id`=21;
UPDATE `category` SET `name`='Bracelets', `status`='1', `home_cat`='1', `seq_no`=4 WHERE `id`=22;
UPDATE `category` SET `name`='Jewellery Sets', `status`='1', `home_cat`='1', `seq_no`=8 WHERE `id`=23;

INSERT INTO `category` (`id`,`name`,`status`,`home_cat`,`seq_no`,`date`,`photo`,`disc`) VALUES
(24,'Pendants','1','1',5,NOW(),'','Pendant necklaces and everyday charms'),
(25,'Anklets','1','1',6,NOW(),'','Delicate anklets and layered ankle chains'),
(26,'Mangalsutras','1','1',7,NOW(),'','Contemporary mangalsutras and everyday designs'),
(27,'Men''s Jewellery','1','1',9,NOW(),'','Chains, bracelets and understated jewellery for men')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`),`status`='1',`home_cat`='1',`seq_no`=VALUES(`seq_no`),`disc`=VALUES(`disc`);

-- Subcategories for the category mega menu. Existing subcategory IDs run through 19.
INSERT INTO `sub_category` (`id`,`cat_id`,`name`,`status`,`date`,`photo`) VALUES
(20,19,'Chain Necklaces','1',NOW(),''),
(21,19,'Pendant Necklaces','1',NOW(),''),
(22,19,'Layered Necklaces','1',NOW(),''),
(23,19,'Initial Necklaces','1',NOW(),''),
(24,19,'Pearl Necklaces','1',NOW(),''),
(25,20,'Stud Earrings','1',NOW(),''),
(26,20,'Hoop Earrings','1',NOW(),''),
(27,20,'Drop Earrings','1',NOW(),''),
(28,20,'Huggie Earrings','1',NOW(),''),
(29,21,'Everyday Rings','1',NOW(),''),
(30,21,'Stackable Rings','1',NOW(),''),
(31,21,'Statement Rings','1',NOW(),''),
(32,21,'Solitaire Rings','1',NOW(),''),
(33,22,'Chain Bracelets','1',NOW(),''),
(34,22,'Charm Bracelets','1',NOW(),''),
(35,22,'Cuffs & Bangles','1',NOW(),''),
(36,24,'Solitaire Pendants','1',NOW(),''),
(37,24,'Initial Pendants','1',NOW(),''),
(38,25,'Minimal Anklets','1',NOW(),''),
(39,25,'Layered Anklets','1',NOW(),''),
(40,26,'Daily Wear Mangalsutras','1',NOW(),''),
(41,26,'Traditional Mangalsutras','1',NOW(),''),
(42,27,'Men''s Chains','1',NOW(),''),
(43,27,'Men''s Bracelets','1',NOW(),''),
(44,23,'Gift Sets','1',NOW(),''),
(45,23,'Occasion Sets','1',NOW(),'')
ON DUPLICATE KEY UPDATE `cat_id`=VALUES(`cat_id`),`name`=VALUES(`name`),`status`='1';

-- Add searchable merchandising terms to the existing demo jewellery products.
UPDATE `product` SET `search_keyword`=CONCAT_WS(' ',`search_keyword`,'everyday minimal chain gold office wear gifting') WHERE `id` IN (307,309);
UPDATE `product` SET `search_keyword`=CONCAT_WS(' ',`search_keyword`,'pearl layered necklace date night party wear') WHERE `id` IN (308);
UPDATE `product` SET `search_keyword`=CONCAT_WS(' ',`search_keyword`,'stud hoop drop earrings party office gifting') WHERE `id` IN (310,311,312);
UPDATE `product` SET `search_keyword`=CONCAT_WS(' ',`search_keyword`,'minimal stackable statement ring wedding gift') WHERE `id` IN (313,314,315);
UPDATE `product` SET `search_keyword`=CONCAT_WS(' ',`search_keyword`,'charm chain bracelet everyday gift') WHERE `id` IN (316,317);
UPDATE `product` SET `search_keyword`=CONCAT_WS(' ',`search_keyword`,'occasion wedding gift jewellery set') WHERE `id`=318;

UPDATE `product` SET `search_keyword`=CONCAT_WS(' ',`search_keyword`,'bestseller best seller') WHERE `id` IN (307,310,311,313);
UPDATE `product` SET `search_keyword`=CONCAT_WS(' ',`search_keyword`,'new new arrival new arrivals') WHERE `id` IN (315,318);

-- Update category and subcategory assignment for current demo products.
UPDATE `product` SET `catagory_id`=19,`sub_catagory_id`=20 WHERE `id` IN (308,309);
UPDATE `product` SET `catagory_id`=19,`sub_catagory_id`=21 WHERE `id`=307;
UPDATE `product` SET `catagory_id`=20,`sub_catagory_id`=25 WHERE `id`=312;
UPDATE `product` SET `catagory_id`=20,`sub_catagory_id`=26 WHERE `id`=311;
UPDATE `product` SET `catagory_id`=20,`sub_catagory_id`=27 WHERE `id`=310;
UPDATE `product` SET `catagory_id`=21,`sub_catagory_id`=29 WHERE `id` IN (313,315);
UPDATE `product` SET `catagory_id`=21,`sub_catagory_id`=30 WHERE `id`=314;
UPDATE `product` SET `catagory_id`=22,`sub_catagory_id`=34 WHERE `id`=316;
UPDATE `product` SET `catagory_id`=22,`sub_catagory_id`=33 WHERE `id`=317;
UPDATE `product` SET `catagory_id`=23,`sub_catagory_id`=44 WHERE `id`=318;

COMMIT;

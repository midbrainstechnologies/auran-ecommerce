-- AURAN JEWELLERY DEMO CATALOGUE
-- Target: the supplied auran_legacy_dev schema (legacy_mysql).
-- IMPORTANT: Back up the database first. This deactivates existing active
-- catalogue products/categories so the storefront presents jewellery only.
-- Historical product/order rows are NOT deleted.
SET NAMES utf8mb4;
START TRANSACTION;

-- Keep the legacy brand ID referenced by the old catalogue, but rebrand it.
UPDATE `brand` SET `name`='Auran Jewellery', `status`='1' WHERE `id`=51;

-- Hide the previous nutrition/apparel catalogue without deleting order history.
UPDATE `product` SET `status`='0' WHERE `status`='1';
UPDATE `category` SET `status`='0' WHERE `status`='1';

-- Jewellery categories (IDs follow the supplied dump's maximum category ID 18).
INSERT INTO `category` (`id`,`name`,`status`,`home_cat`,`seq_no`,`date`,`photo`,`disc`) VALUES
(19,'Necklaces','1','1',1,NOW(),'','Everyday chains, pendants and statement necklaces'),
(20,'Earrings','1','1',2,NOW(),'','Studs, hoops and elegant drop earrings'),
(21,'Rings','1','1',3,NOW(),'','Stackable bands and statement rings'),
(22,'Bracelets','1','1',4,NOW(),'','Delicate chains, cuffs and charm bracelets'),
(23,'Jewellery Sets','1','1',5,NOW(),'','Thoughtful sets for celebrations and gifting')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`),`status`='1',`home_cat`='1',`seq_no`=VALUES(`seq_no`),`disc`=VALUES(`disc`);

-- Jewellery finish / metal-tone options.
INSERT INTO `color` (`id`,`status`,`date`,`name`,`color_code`) VALUES
(35,'1',NOW(),'Yellow Gold','#C9A45C'),
(36,'1',NOW(),'Rose Gold','#B76E79'),
(37,'1',NOW(),'Silver','#C6C8CC')
ON DUPLICATE KEY UPDATE `status`='1',`name`=VALUES(`name`),`color_code`=VALUES(`color_code`);

-- Ring sizes. Non-ring pieces use the existing Free Size row (size.id=12).
INSERT INTO `size` (`id`,`name`,`size`,`remark`,`date`,`status`) VALUES
(13,'Ring Size','6','Jewellery ring size',NOW(),'1'),
(14,'Ring Size','7','Jewellery ring size',NOW(),'1'),
(15,'Ring Size','8','Jewellery ring size',NOW(),'1'),
(16,'Ring Size','9','Jewellery ring size',NOW(),'1'),
(17,'Ring Size','10','Jewellery ring size',NOW(),'1'),
(18,'Ring Size','11','Jewellery ring size',NOW(),'1')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`),`size`=VALUES(`size`),`remark`=VALUES(`remark`),`status`='1';

-- Demo jewellery products. Product IDs 307-318 follow the supplied dump's max ID 306.
-- Images are Unsplash-hosted demo photos; replace with your own product photography before launch.
INSERT INTO `product`
(`id`,`date`,`status`,`temp_id`,`catagory_id`,`sub_catagory_id`,`child_catagory_id`,`brand_id`,`home_cat`,`product_name`,`product_photo`,`meta_dis`,`meta_keyword`,`product_description`,`search_keyword`,`mrp`,`selling`,`shopkeeper_mrp`,`shopkeeper_selling`)
VALUES
(307,NOW(),'1','AUR-JWL-307','19','','','51','1','Celeste Pearl Pendant Necklace','https://images.unsplash.com/photo-1625792508272-bc6ad2788b14?auto=format&fit=crop&w=1200&q=85','Minimal pearl pendant necklace','necklace, pearl, pendant, gold','A delicate pendant necklace designed to bring a subtle glow to everyday dressing. A demo catalogue description; confirm material and plating before publishing.','necklace pearl pendant gold jewellery',3499,2499,0,0),
(308,NOW(),'1','AUR-JWL-308','19','','','51','1','Aurelia Layered Chain Necklace','https://images.unsplash.com/photo-1625792508272-bc6ad2788b14?auto=format&fit=crop&w=1200&q=85','Layered gold-tone chain necklace','necklace, layered, chain, gold','A versatile layered chain necklace for effortless day-to-evening styling. Demo product data; material claims must be verified.','layered chain necklace gold',4299,3299,0,0),
(309,NOW(),'1','AUR-JWL-309','19','','','51','1','Noor Minimal Gold Chain','https://images.unsplash.com/photo-1625792508272-bc6ad2788b14?auto=format&fit=crop&w=1200&q=85','Minimal everyday chain','necklace, chain, minimal','A clean, understated chain that layers beautifully or makes a quiet statement on its own. Demo product data.','minimal gold chain necklace',2499,1899,0,0),
(310,NOW(),'1','AUR-JWL-310','20','','','51','1','Mira Pearl Drop Earrings','https://images.unsplash.com/photo-1723361656146-f201d215c49c?auto=format&fit=crop&w=1200&q=85','Pearl-inspired drop earrings','earrings, pearl, drop','Elegant drop earrings for dinners, celebrations and everyday moments. Demo product data; confirm material details.','pearl drop earrings',1999,1499,0,0),
(311,NOW(),'1','AUR-JWL-311','20','','','51','1','Elara Gold Hoop Earrings','https://images.unsplash.com/photo-1723361656146-f201d215c49c?auto=format&fit=crop&w=1200&q=85','Classic gold-tone hoop earrings','earrings, hoops, gold','A timeless hoop silhouette designed to pair with almost everything. Demo product data.','gold hoop earrings',1799,1299,0,0),
(312,NOW(),'1','AUR-JWL-312','20','','','51','1','Sia Everyday Stud Earrings','https://images.unsplash.com/photo-1723361656146-f201d215c49c?auto=format&fit=crop&w=1200&q=85','Minimal stud earrings','earrings, studs, everyday','A simple pair of studs for a polished everyday look. Demo product data; stone and metal specifications are placeholders.','stud earrings minimal',1499,999,0,0),
(313,NOW(),'1','AUR-JWL-313','21','','','51','1','Solstice Solitaire Ring','https://images.unsplash.com/photo-1705326455036-0fab8ecba04d?auto=format&fit=crop&w=1200&q=85','Solitaire-inspired ring','ring, solitaire, gold','A refined solitaire-inspired ring with a clean, elegant profile. Demo product data; do not treat as a certified gemstone or precious-metal claim.','solitaire ring gold',3699,2799,0,0),
(314,NOW(),'1','AUR-JWL-314','21','','','51','1','Aster Stackable Band Ring','https://images.unsplash.com/photo-1705326455036-0fab8ecba04d?auto=format&fit=crop&w=1200&q=85','Stackable band ring','ring, band, stackable','A delicate band designed to be worn alone or stacked with your favourites. Demo product data.','stackable band ring',2499,1899,0,0),
(315,NOW(),'1','AUR-JWL-315','21','','','51','1','Luna Adjustable Ring','https://images.unsplash.com/photo-1705326455036-0fab8ecba04d?auto=format&fit=crop&w=1200&q=85','Adjustable everyday ring','ring, adjustable, minimal','An easy-to-style adjustable ring for a simple finishing touch. Demo product data; verify actual sizing range.','adjustable ring',2199,1599,0,0),
(316,NOW(),'1','AUR-JWL-316','22','','','51','1','Eden Charm Bracelet','https://images.unsplash.com/photo-1708220040823-7171b8369b38?auto=format&fit=crop&w=1200&q=85','Delicate charm bracelet','bracelet, charm, gold','A delicate bracelet with a charming, understated look. Demo product data.','charm bracelet gold',2999,2199,0,0),
(317,NOW(),'1','AUR-JWL-317','22','','','51','1','Tara Delicate Chain Bracelet','https://images.unsplash.com/photo-1708220040823-7171b8369b38?auto=format&fit=crop&w=1200&q=85','Minimal chain bracelet','bracelet, chain, minimal','A light chain bracelet made for easy everyday styling. Demo product data.','chain bracelet',2399,1799,0,0),
(318,NOW(),'1','AUR-JWL-318','23','','','51','1','Amara Celebration Jewellery Set','https://images.unsplash.com/photo-1723361656146-f201d215c49c?auto=format&fit=crop&w=1200&q=85','Coordinated jewellery set','jewellery set, gifting, occasion','A coordinated jewellery set for celebrations and thoughtful gifting. Demo product data; confirm the included pieces and materials.','jewellery set occasion gift',6499,4999,0,0)
ON DUPLICATE KEY UPDATE
`status`='1',`catagory_id`=VALUES(`catagory_id`),`brand_id`=VALUES(`brand_id`),`home_cat`='1',
`product_name`=VALUES(`product_name`),`product_photo`=VALUES(`product_photo`),`meta_dis`=VALUES(`meta_dis`),
`meta_keyword`=VALUES(`meta_keyword`),`product_description`=VALUES(`product_description`),
`search_keyword`=VALUES(`search_keyword`),`mrp`=VALUES(`mrp`),`selling`=VALUES(`selling`);

-- Variants and inventory. IDs 1546+ follow the supplied dump's max stock ID 1545.
-- One variant for one-size jewellery; six sizes for the ring designs.
INSERT INTO `stock_table`
(`id`,`status`,`date`,`product_id`,`color_id`,`mrp_price`,`stock`,`stock_left`,`size_id`,`selling_price`,`shopkeeper_mrp_price`,`shopkeeper_selling_price`)
VALUES
(1546,'1',NOW(),307,35,3499,12,12,12,2499,0,0),
(1547,'1',NOW(),308,35,4299,10,10,12,3299,0,0),
(1548,'1',NOW(),309,35,2499,15,15,12,1899,0,0),
(1549,'1',NOW(),310,35,1999,12,12,12,1499,0,0),
(1550,'1',NOW(),311,35,1799,15,15,12,1299,0,0),
(1551,'1',NOW(),312,35,1499,20,20,12,999,0,0),
(1552,'1',NOW(),313,35,3699,3,3,13,2799,0,0),
(1553,'1',NOW(),313,35,3699,3,3,14,2799,0,0),
(1554,'1',NOW(),313,35,3699,3,3,15,2799,0,0),
(1555,'1',NOW(),314,35,2499,3,3,13,1899,0,0),
(1556,'1',NOW(),314,35,2499,3,3,14,1899,0,0),
(1557,'1',NOW(),314,35,2499,3,3,15,1899,0,0),
(1558,'1',NOW(),315,36,2199,8,8,12,1599,0,0),
(1559,'1',NOW(),316,35,2999,12,12,12,2199,0,0),
(1560,'1',NOW(),317,37,2399,12,12,12,1799,0,0),
(1561,'1',NOW(),318,35,6499,6,6,12,4999,0,0)
ON DUPLICATE KEY UPDATE
`status`='1',`product_id`=VALUES(`product_id`),`color_id`=VALUES(`color_id`),
`mrp_price`=VALUES(`mrp_price`),`stock`=VALUES(`stock`),`stock_left`=VALUES(`stock_left`),
`size_id`=VALUES(`size_id`),`selling_price`=VALUES(`selling_price`);

COMMIT;

-- Optional: set merchandising flags if you already applied the merchandising migration:
-- UPDATE product SET is_featured=1, featured_order=1 WHERE id IN (307,310,313,316);
-- UPDATE product SET is_bestseller=1 WHERE id IN (307,310,311);
-- UPDATE product SET is_new=1 WHERE id IN (315,318);

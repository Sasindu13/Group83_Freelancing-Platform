-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3308
-- Generation Time: Dec 09, 2026 at 02:01 PM
-- Server version: 9.7.4
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `freelancer`
--

DELIMITER $$
--
-- Procedures
--
DROP PROCEDURE IF EXISTS `sp_assign_freelancer`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_assign_freelancer` (IN `p_proposal_id` INT, IN `p_client_id` INT, OUT `p_assignment_id` INT)   BEGIN
    DECLARE v_project_id     INT;
    DECLARE v_freelancer_id  INT;
    DECLARE v_bid            DECIMAL(12,2);
    DECLARE v_days           INT;
    DECLARE v_prop_status    VARCHAR(20);
    DECLARE v_project_status VARCHAR(20);
    DECLARE v_owner          INT;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SELECT pr.project_id, pr.freelancer_id, pr.bid_amount, pr.estimated_days, pr.status,
           p.status, p.client_id
      INTO v_project_id, v_freelancer_id, v_bid, v_days, v_prop_status,
           v_project_status, v_owner
      FROM proposals pr
      JOIN projects p ON p.project_id = pr.project_id
     WHERE pr.proposal_id = p_proposal_id;

    IF v_project_id IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Proposal not found.';
    END IF;
    IF p_client_id IS NOT NULL AND v_owner <> p_client_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'You can only select freelancers for your own projects.';
    END IF;
    IF v_project_status <> 'open' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This project is no longer open.';
    END IF;
    IF v_prop_status <> 'pending' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only pending proposals can be accepted.';
    END IF;

    START TRANSACTION;
        INSERT INTO assignments (project_id, freelancer_id, proposal_id, agreed_amount, start_date, due_date)
        VALUES (v_project_id, v_freelancer_id, p_proposal_id, v_bid,
                CURDATE(), DATE_ADD(CURDATE(), INTERVAL v_days DAY));
        SET p_assignment_id = LAST_INSERT_ID();
    COMMIT;
END$$

DROP PROCEDURE IF EXISTS `sp_create_project`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_create_project` (IN `p_client_id` INT, IN `p_category_id` INT, IN `p_service_id` INT, IN `p_title` VARCHAR(150), IN `p_description` TEXT, IN `p_budget_min` DECIMAL(12,2), IN `p_budget_max` DECIMAL(12,2), IN `p_deadline` DATE, IN `p_skill_ids` VARCHAR(255), OUT `p_project_id` INT)   BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_deadline <= CURDATE() THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Deadline must be a future date.';
    END IF;
    IF TRIM(IFNULL(p_title, '')) = '' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Project title is required.';
    END IF;

    START TRANSACTION;
        INSERT INTO projects (client_id, category_id, service_id, title, description,
                              budget_min, budget_max, deadline)
        VALUES (p_client_id, p_category_id, NULLIF(p_service_id, 0), TRIM(p_title), p_description,
                p_budget_min, p_budget_max, p_deadline);

        SET p_project_id = LAST_INSERT_ID();

        IF p_skill_ids IS NOT NULL AND p_skill_ids <> '' THEN
            INSERT INTO project_skills (project_id, skill_id, importance)
            SELECT p_project_id, skill_id, 'required'
              FROM skills
             WHERE FIND_IN_SET(skill_id, REPLACE(p_skill_ids, ' ', '')) > 0;
        END IF;
    COMMIT;
END$$

DROP PROCEDURE IF EXISTS `sp_find_freelancers_by_skills`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_find_freelancers_by_skills` (IN `p_skill_ids` VARCHAR(255), IN `p_min_rating` DECIMAL(3,2))   BEGIN
    SELECT  f.freelancer_id,
            u.full_name,
            u.email,
            f.headline,
            f.hourly_rate,
            f.availability,
            f.avg_rating,
            COUNT(fs.skill_id) AS matched_skills,
            GROUP_CONCAT(CONCAT(s.skill_name, ' (', fs.proficiency, ')')
                         ORDER BY s.skill_name SEPARATOR ', ') AS matched_skill_list
      FROM freelancers f
      JOIN users u              ON u.user_id        = f.user_id
      JOIN freelancer_skills fs ON fs.freelancer_id = f.freelancer_id
      JOIN skills s             ON s.skill_id       = fs.skill_id
     WHERE FIND_IN_SET(fs.skill_id, REPLACE(p_skill_ids, ' ', '')) > 0
       AND u.status = 'active'
       AND f.avg_rating >= IFNULL(p_min_rating, 0)
     GROUP BY f.freelancer_id, u.full_name, u.email, f.headline, f.hourly_rate, f.availability, f.avg_rating
     ORDER BY matched_skills DESC, f.avg_rating DESC, f.hourly_rate ASC;
END$$

DROP PROCEDURE IF EXISTS `sp_freelancer_report`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_freelancer_report` (IN `p_freelancer_id` INT)   BEGIN
    SELECT * FROM vw_freelancer_project_summary WHERE freelancer_id = p_freelancer_id;

    SELECT  p.project_id, p.title, cat.name AS category_name,
            a.agreed_amount, a.amount_paid, a.outstanding_amount, a.payment_status,
            a.status AS assignment_status, a.progress, a.start_date, a.due_date,
            (SELECT r.rating FROM reviews r
              WHERE r.assignment_id = a.assignment_id AND r.reviewer_role = 'client') AS client_rating
      FROM assignments a
      JOIN projects p        ON p.project_id    = a.project_id
      JOIN ai_categories cat ON cat.category_id = p.category_id
     WHERE a.freelancer_id = p_freelancer_id
     ORDER BY a.start_date DESC;
END$$

DROP PROCEDURE IF EXISTS `sp_project_report`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_project_report` (IN `p_status` VARCHAR(20))   BEGIN
    SELECT  p.project_id,
            p.title,
            cat.name AS category_name,
            COALESCE(c.organization_name, u.full_name) AS client_name,
            p.budget_min, p.budget_max, p.deadline, p.status,
            (SELECT COUNT(*) FROM proposals pr WHERE pr.project_id = p.project_id) AS proposal_count,
            (SELECT ROUND(AVG(pr.bid_amount), 2) FROM proposals pr WHERE pr.project_id = p.project_id) AS avg_bid,
            fu.full_name AS freelancer_name,
            a.agreed_amount, a.amount_paid, a.progress
      FROM projects p
      JOIN ai_categories cat ON cat.category_id = p.category_id
      JOIN clients c         ON c.client_id     = p.client_id
      JOIN users u           ON u.user_id       = c.user_id
      LEFT JOIN assignments a ON a.project_id   = p.project_id
      LEFT JOIN freelancers f ON f.freelancer_id = a.freelancer_id
      LEFT JOIN users fu      ON fu.user_id      = f.user_id
     WHERE p_status IS NULL OR p_status = '' OR p.status = p_status
     ORDER BY p.created_at DESC;
END$$

DROP PROCEDURE IF EXISTS `sp_revenue_report`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_revenue_report` (IN `p_start` DATE, IN `p_end` DATE)   BEGIN
    SELECT  DATE_FORMAT(pay.paid_at, '%Y-%m')                                     AS period,
            COUNT(*)                                                              AS payment_count,
            SUM(pay.amount)                                                       AS gross_amount,
            ROUND(SUM(pay.amount * a.platform_fee / a.agreed_amount), 2)          AS platform_revenue,
            ROUND(SUM(pay.amount - pay.amount * a.platform_fee / a.agreed_amount), 2) AS freelancer_payout
      FROM payments pay
      JOIN assignments a ON a.assignment_id = pay.assignment_id
     WHERE pay.status = 'completed'
       AND DATE(pay.paid_at) BETWEEN p_start AND p_end
     GROUP BY DATE_FORMAT(pay.paid_at, '%Y-%m')
     ORDER BY period;
END$$

--
-- Functions
--
DROP FUNCTION IF EXISTS `fn_freelancer_earnings`$$
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_freelancer_earnings` (`p_freelancer_id` INT) RETURNS DECIMAL(12,2) READS SQL DATA BEGIN
    DECLARE v_total DECIMAL(12,2);
    SELECT IFNULL(SUM(a.amount_paid - (a.amount_paid * a.platform_fee / a.agreed_amount)), 0)
      INTO v_total
      FROM assignments a
     WHERE a.freelancer_id = p_freelancer_id;
    RETURN ROUND(v_total, 2);
END$$

DROP FUNCTION IF EXISTS `fn_freelancer_rating`$$
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_freelancer_rating` (`p_freelancer_id` INT) RETURNS DECIMAL(3,2) READS SQL DATA BEGIN
    DECLARE v_rating DECIMAL(3,2);
    SELECT IFNULL(ROUND(AVG(r.rating), 2), 0.00) INTO v_rating
      FROM reviews r
      JOIN assignments a ON a.assignment_id = r.assignment_id
     WHERE a.freelancer_id = p_freelancer_id
       AND r.reviewer_role = 'client';
    RETURN v_rating;
END$$

DROP FUNCTION IF EXISTS `fn_platform_fee`$$
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_platform_fee` (`p_amount` DECIMAL(12,2)) RETURNS DECIMAL(12,2) DETERMINISTIC NO SQL BEGIN
    DECLARE v_rate DECIMAL(5,4);
    IF p_amount IS NULL OR p_amount <= 0 THEN
        RETURN 0.00;
    END IF;
    IF p_amount <= 1000 THEN
        SET v_rate = 0.10;
    ELSEIF p_amount <= 5000 THEN
        SET v_rate = 0.08;
    ELSE
        SET v_rate = 0.05;
    END IF;
    RETURN ROUND(p_amount * v_rate, 2);
END$$

DROP FUNCTION IF EXISTS `fn_skill_match_percent`$$
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_skill_match_percent` (`p_freelancer_id` INT, `p_project_id` INT) RETURNS INT READS SQL DATA BEGIN
    DECLARE v_total INT DEFAULT 0;
    DECLARE v_match INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total FROM project_skills WHERE project_id = p_project_id;
    IF v_total = 0 THEN
        RETURN 0;
    END IF;
    SELECT COUNT(*) INTO v_match
      FROM project_skills ps
      JOIN freelancer_skills fs ON fs.skill_id = ps.skill_id
     WHERE ps.project_id = p_project_id
       AND fs.freelancer_id = p_freelancer_id;
    RETURN ROUND(v_match * 100 / v_total);
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `ai_categories`
--

DROP TABLE IF EXISTS `ai_categories`;
CREATE TABLE IF NOT EXISTS `ai_categories` (
  `category_id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_categories_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ai_categories`
--

INSERT INTO `ai_categories` (`category_id`, `name`, `description`) VALUES
(1, 'Machine Learning', 'Supervised and unsupervised predictive modelling.'),
(2, 'Deep Learning', 'Neural networks, CNNs, RNNs and transformers.'),
(3, 'Natural Language Processing', 'Text understanding, chatbots and language models.'),
(4, 'Computer Vision', 'Image and video analysis, detection and recognition.'),
(5, 'Generative AI', 'LLMs, diffusion models and content generation.'),
(6, 'Data Analytics', 'Data cleaning, visualisation and business intelligence.'),
(7, 'Reinforcement Learning', 'Agents that learn from rewards and simulations.'),
(8, 'Speech & Audio AI', 'Speech-to-text, text-to-speech and audio analysis.'),
(9, 'MLOps', 'Deployment, monitoring and lifecycle of ML models.'),
(10, 'AI Automation & Robotics', 'Intelligent automation and robotic perception.'),
(11, 'test', 'test1 1234'),
(12, 'test 2', 'sssss');

-- --------------------------------------------------------

--
-- Table structure for table `ai_services`
--

DROP TABLE IF EXISTS `ai_services`;
CREATE TABLE IF NOT EXISTS `ai_services` (
  `service_id` int NOT NULL AUTO_INCREMENT,
  `category_id` int NOT NULL,
  `service_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `base_price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`service_id`),
  UNIQUE KEY `uq_services_name` (`service_name`),
  KEY `fk_services_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ai_services`
--

INSERT INTO `ai_services` (`service_id`, `category_id`, `service_name`, `description`, `base_price`, `is_active`) VALUES
(1, 1, 'Predictive Model Development', 'Regression / classification models on tabular data.', 1500.00, 1),
(2, 2, 'Custom Neural Network Training', 'Design and training of bespoke deep learning models.', 2500.00, 1),
(3, 3, 'Chatbot Development', 'Conversational assistants for websites and apps.', 2000.00, 1),
(4, 3, 'Text Classification & Sentiment', 'Classify documents and detect sentiment.', 1200.00, 1),
(5, 4, 'Object Detection System', 'Detect and track objects in images or video.', 3000.00, 1),
(6, 4, 'Image Classification', 'Classify images into categories.', 1800.00, 1),
(7, 5, 'LLM Integration & Fine-tuning', 'Connect or fine-tune LLMs for business use.', 3500.00, 1),
(8, 5, 'AI Image & Content Generation', 'Generate marketing images and copy with AI.', 1000.00, 1),
(9, 6, 'Business Intelligence Dashboard', 'Interactive dashboards with Power BI.', 900.00, 1),
(10, 6, 'Data Cleaning & EDA', 'Clean raw data and produce exploratory analysis.', 600.00, 1),
(11, 8, 'Voice Assistant Development', 'Speech-enabled assistants and transcription tools.', 2800.00, 1),
(12, 9, 'ML Model Deployment', 'Deploy models to the cloud with monitoring.', 1600.00, 1),
(13, 1, 'Recommendation Engine', 'Personalised product/content recommendations.', 2200.00, 1);

-- --------------------------------------------------------

--
-- Table structure for table `assignments`
--

DROP TABLE IF EXISTS `assignments`;
CREATE TABLE IF NOT EXISTS `assignments` (
  `assignment_id` int NOT NULL AUTO_INCREMENT,
  `project_id` int NOT NULL,
  `freelancer_id` int NOT NULL,
  `proposal_id` int NOT NULL,
  `agreed_amount` decimal(12,2) NOT NULL,
  `platform_fee` decimal(12,2) NOT NULL DEFAULT '0.00',
  `amount_paid` decimal(12,2) NOT NULL DEFAULT '0.00',
  `outstanding_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `payment_status` enum('unpaid','partial','paid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unpaid',
  `progress` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `status` enum('active','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `start_date` date NOT NULL,
  `due_date` date NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`assignment_id`),
  UNIQUE KEY `uq_assignments_project` (`project_id`),
  UNIQUE KEY `uq_assignments_proposal` (`proposal_id`),
  KEY `fk_assignments_freelancer` (`freelancer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `assignments`
--

INSERT INTO `assignments` (`assignment_id`, `project_id`, `freelancer_id`, `proposal_id`, `agreed_amount`, `platform_fee`, `amount_paid`, `outstanding_amount`, `payment_status`, `progress`, `status`, `start_date`, `due_date`, `completed_at`) VALUES
(1, 1, 2, 1, 3000.00, 240.00, 3000.00, 0.00, 'paid', 100, 'completed', '2026-01-20', '2026-02-19', '2026-02-18 17:00:00'),
(2, 2, 3, 3, 2500.00, 200.00, 2500.00, 0.00, 'paid', 100, 'completed', '2026-01-25', '2026-02-19', '2026-02-17 17:00:00'),
(3, 3, 3, 5, 2000.00, 160.00, 2000.00, 0.00, 'paid', 100, 'completed', '2026-02-06', '2026-02-26', '2026-02-25 17:00:00'),
(4, 4, 8, 7, 1200.00, 96.00, 1200.00, 0.00, 'paid', 100, 'completed', '2026-02-14', '2026-03-01', '2026-02-28 17:00:00'),
(5, 5, 9, 9, 3500.00, 280.00, 1000.00, 2500.00, 'partial', 60, 'active', '2026-03-06', '2026-04-15', NULL),
(6, 6, 6, 11, 4500.00, 360.00, 2000.00, 2500.00, 'partial', 45, 'active', '2026-03-16', '2026-04-30', NULL),
(7, 7, 5, 13, 1000.00, 100.00, 1000.00, 0.00, 'paid', 100, 'completed', '2026-04-08', '2026-04-20', '2026-04-19 17:00:00'),
(8, 8, 6, 14, 450.00, 45.00, 450.00, 0.00, 'paid', 100, 'completed', '2026-05-04', '2026-05-11', '2026-05-10 17:00:00'),
(9, 9, 2, 15, 2600.00, 208.00, 1300.00, 1300.00, 'partial', 35, 'active', '2026-07-12', '2026-08-11', NULL),
(10, 10, 4, 17, 2400.00, 192.00, 600.00, 1800.00, 'partial', 20, 'active', '2026-08-22', '2026-09-21', NULL);

--
-- Triggers `assignments`
--
DROP TRIGGER IF EXISTS `trg_assignments_after_insert`;
DELIMITER $$
CREATE TRIGGER `trg_assignments_after_insert` AFTER INSERT ON `assignments` FOR EACH ROW BEGIN
    UPDATE projects  SET status = 'in_progress' WHERE project_id = NEW.project_id;
    UPDATE proposals SET status = 'accepted'    WHERE proposal_id = NEW.proposal_id;
    UPDATE proposals SET status = 'rejected'
     WHERE project_id = NEW.project_id
       AND proposal_id <> NEW.proposal_id
       AND status = 'pending';
END
$$
DELIMITER ;
DROP TRIGGER IF EXISTS `trg_assignments_after_update`;
DELIMITER $$
CREATE TRIGGER `trg_assignments_after_update` AFTER UPDATE ON `assignments` FOR EACH ROW BEGIN
    IF NEW.status <> OLD.status THEN
        IF NEW.status = 'completed' THEN
            UPDATE projects SET status = 'completed' WHERE project_id = NEW.project_id;
        ELSEIF NEW.status = 'cancelled' THEN
            UPDATE projects SET status = 'cancelled' WHERE project_id = NEW.project_id;
        END IF;
    END IF;
END
$$
DELIMITER ;
DROP TRIGGER IF EXISTS `trg_assignments_before_insert`;
DELIMITER $$
CREATE TRIGGER `trg_assignments_before_insert` BEFORE INSERT ON `assignments` FOR EACH ROW BEGIN
    SET NEW.platform_fee       = fn_platform_fee(NEW.agreed_amount);
    SET NEW.amount_paid        = 0;
    SET NEW.outstanding_amount = NEW.agreed_amount;
    SET NEW.payment_status     = 'unpaid';
END
$$
DELIMITER ;
DROP TRIGGER IF EXISTS `trg_assignments_before_update`;
DELIMITER $$
CREATE TRIGGER `trg_assignments_before_update` BEFORE UPDATE ON `assignments` FOR EACH ROW BEGIN
    IF NEW.agreed_amount <> OLD.agreed_amount THEN
        SET NEW.platform_fee = fn_platform_fee(NEW.agreed_amount);
    END IF;
    SET NEW.outstanding_amount = NEW.agreed_amount - NEW.amount_paid;
    SET NEW.payment_status = CASE
        WHEN NEW.amount_paid <= 0                 THEN 'unpaid'
        WHEN NEW.amount_paid >= NEW.agreed_amount THEN 'paid'
        ELSE 'partial'
    END;
    IF NEW.status = 'completed' AND OLD.status <> 'completed' THEN
        SET NEW.progress     = 100;
        SET NEW.completed_at = IFNULL(NEW.completed_at, NOW());
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `clients`
--

DROP TABLE IF EXISTS `clients`;
CREATE TABLE IF NOT EXISTS `clients` (
  `client_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `client_type` enum('individual','organization') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'individual',
  `organization_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `industry` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Sri Lanka',
  `website` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`client_id`),
  UNIQUE KEY `uq_clients_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `clients`
--

INSERT INTO `clients` (`client_id`, `user_id`, `client_type`, `organization_name`, `industry`, `country`, `website`) VALUES
(1, 14, 'organization', 'MediCare Lanka Hospitals', 'Healthcare', 'Sri Lanka', 'https://medicare.lk'),
(2, 15, 'organization', 'RetailHub (Pvt) Ltd', 'Retail', 'Sri Lanka', 'https://retailhub.lk'),
(3, 16, 'organization', 'FinEdge Bank', 'Banking', 'Sri Lanka', 'https://finedge.lk'),
(4, 17, 'individual', NULL, 'Consulting', 'United Kingdom', NULL),
(5, 18, 'organization', 'AgroTech Solutions', 'Agriculture', 'Sri Lanka', 'https://agrotech.lk'),
(6, 19, 'organization', 'EduSmart Academy', 'Education', 'Sri Lanka', 'https://edusmart.lk'),
(7, 20, 'organization', 'LogiTrack Logistics', 'Logistics', 'Sri Lanka', 'https://logitrack.lk'),
(8, 21, 'individual', NULL, 'Marketing', 'Australia', NULL),
(9, 22, 'organization', 'CityAuto Motors', 'Automotive', 'Sri Lanka', 'https://cityauto.lk'),
(10, 23, 'organization', 'GreenEnergy Corporation', 'Energy', 'Sri Lanka', 'https://greenenergy.lk');

-- --------------------------------------------------------

--
-- Table structure for table `complaints`
--

DROP TABLE IF EXISTS `complaints`;
CREATE TABLE IF NOT EXISTS `complaints` (
  `complaint_id` int NOT NULL AUTO_INCREMENT,
  `raised_by` int NOT NULL,
  `project_id` int DEFAULT NULL,
  `subject` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('open','in_review','resolved','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `resolution` text COLLATE utf8mb4_unicode_ci,
  `handled_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`complaint_id`),
  KEY `fk_complaints_raised` (`raised_by`),
  KEY `fk_complaints_project` (`project_id`),
  KEY `fk_complaints_handler` (`handled_by`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `complaints`
--

INSERT INTO `complaints` (`complaint_id`, `raised_by`, `project_id`, `subject`, `description`, `status`, `resolution`, `handled_by`, `created_at`, `resolved_at`) VALUES
(1, 21, 8, 'Images do not match brand guide', 'Several delivered images use the wrong colour palette.', 'resolved', 'Freelancer re-generated 12 images at no cost.', 1, '2026-05-12 11:00:00', '2026-05-15 10:00:00'),
(2, 17, 4, 'Chatbot misses some FAQs', 'The bot fails to answer pricing questions.', 'resolved', 'Training data extended; issue fixed.', 2, '2026-02-26 09:00:00', '2026-02-28 12:00:00'),
(3, 8, 7, 'Scope change without extra payment', 'Client asked for two extra report pages after agreement.', 'closed', 'Both parties agreed on the original scope.', 1, '2026-04-15 10:00:00', '2026-04-18 10:00:00'),
(4, 18, 5, 'Progress update delayed', 'No update received for more than a week.', 'in_review', NULL, 1, '2026-11-15 09:00:00', NULL),
(5, 19, 6, 'Clarification on milestone 2', 'Need clarity on what milestone 2 includes before paying.', 'open', NULL, NULL, '2026-11-28 10:00:00', NULL),
(6, 7, 10, 'Late data delivery from client', 'Historical data has not been provided yet.', 'in_review', NULL, 2, '2026-11-20 14:00:00', NULL),
(7, 22, 9, 'Camera footage format issue', 'Freelancer needs footage converted, delaying work.', 'open', NULL, NULL, '2026-11-25 12:00:00', NULL),
(8, 12, 1, 'Proposal rejected without feedback', 'Would like feedback on why my proposal was not chosen.', 'closed', 'Explained that clients may choose any proposal.', 2, '2026-01-22 10:00:00', '2026-01-23 09:00:00'),
(9, 14, NULL, 'Invoice download not working', 'Cannot download a PDF invoice from the payments page.', 'open', NULL, NULL, '2026-12-01 09:00:00', NULL),
(10, 5, NULL, 'Request to verify my profile', 'Please add a verified badge after ID check.', 'resolved', 'Identity documents verified.', 1, '2026-01-10 10:00:00', '2026-01-12 10:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `freelancers`
--

DROP TABLE IF EXISTS `freelancers`;
CREATE TABLE IF NOT EXISTS `freelancers` (
  `freelancer_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `headline` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bio` text COLLATE utf8mb4_unicode_ci,
  `country` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Sri Lanka',
  `hourly_rate` decimal(10,2) NOT NULL DEFAULT '0.00',
  `experience_years` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `availability` enum('available','busy','unavailable') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `portfolio_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avg_rating` decimal(3,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`freelancer_id`),
  UNIQUE KEY `uq_freelancers_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `freelancers`
--

INSERT INTO `freelancers` (`freelancer_id`, `user_id`, `headline`, `bio`, `country`, `hourly_rate`, `experience_years`, `availability`, `portfolio_url`, `avg_rating`) VALUES
(1, 4, 'NLP & Generative AI Engineer', 'Builds chatbots, RAG pipelines and LLM-powered tools for businesses.', 'Sri Lanka', 35.00, 6, 'available', 'https://github.com/nimalp', 0.00),
(2, 5, 'Computer Vision Specialist', 'Object detection, medical imaging and image segmentation with PyTorch.', 'Pakistan', 40.00, 7, 'busy', 'https://ayeshakhan.dev', 5.00),
(3, 6, 'Machine Learning Engineer', 'Predictive models, recommender systems and credit-risk scoring.', 'Sri Lanka', 30.00, 5, 'available', 'https://github.com/dsilva', 4.50),
(4, 7, 'Deep Learning Researcher', 'Custom neural network design, time-series forecasting and model tuning.', 'India', 45.00, 8, 'busy', 'https://priyaraman.ai', 0.00),
(5, 8, 'Data Analyst & BI Developer', 'SQL, Power BI dashboards, data cleaning and exploratory data analysis.', 'Sri Lanka', 20.00, 4, 'available', 'https://kasunbi.com', 5.00),
(6, 9, 'Generative AI Creator', 'LLM fine-tuning, prompt engineering and AI image generation workflows.', 'Spain', 38.00, 4, 'busy', 'https://sofiagenai.es', 3.00),
(7, 10, 'MLOps Engineer', 'Deploys ML models with Docker, Kubernetes, MLflow and CI/CD pipelines.', 'Sri Lanka', 32.00, 5, 'available', 'https://github.com/ravif', 0.00),
(8, 11, 'NLP Engineer', 'Text classification, sentiment analysis and conversational agents.', 'Singapore', 42.00, 6, 'available', 'https://emilyb.io', 4.00),
(9, 12, 'Computer Vision & Robotics Engineer', 'Real-time detection with YOLO and OpenCV for industrial automation.', 'Sri Lanka', 28.00, 3, 'busy', 'https://github.com/tharinduw', 0.00),
(10, 13, 'Speech & Audio AI Developer', 'Speech recognition, voice assistants and audio classification.', 'Ireland', 36.00, 5, 'unavailable', 'https://liamwalker.ie', 0.00);

-- --------------------------------------------------------

--
-- Table structure for table `freelancer_services`
--

DROP TABLE IF EXISTS `freelancer_services`;
CREATE TABLE IF NOT EXISTS `freelancer_services` (
  `freelancer_id` int NOT NULL,
  `service_id` int NOT NULL,
  `custom_rate` decimal(12,2) NOT NULL,
  `delivery_days` smallint UNSIGNED NOT NULL DEFAULT '7',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`freelancer_id`,`service_id`),
  KEY `fk_fsv_service` (`service_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `freelancer_services`
--

INSERT INTO `freelancer_services` (`freelancer_id`, `service_id`, `custom_rate`, `delivery_days`, `description`) VALUES
(1, 3, 1800.00, 20, 'RAG-based chatbot with admin panel.'),
(1, 7, 3200.00, 30, 'LLM integration using open and hosted models.'),
(2, 5, 3000.00, 30, 'YOLOv8 detection with deployment.'),
(2, 6, 1700.00, 21, 'Transfer-learning image classifiers.'),
(3, 1, 1400.00, 18, 'End-to-end predictive model with report.'),
(3, 10, 550.00, 7, 'Quick EDA with notebook.'),
(3, 13, 2300.00, 25, 'Collaborative + content based recommender.'),
(4, 2, 2600.00, 30, 'Custom CNN / LSTM architectures.'),
(4, 6, 2000.00, 20, 'High accuracy image classification.'),
(5, 9, 850.00, 10, 'Power BI dashboard with DAX measures.'),
(5, 10, 500.00, 5, 'Data cleaning and EDA report.'),
(6, 7, 4000.00, 40, 'Domain specific LLM fine-tuning.'),
(6, 8, 400.00, 5, 'Stable Diffusion image packs.'),
(7, 1, 1600.00, 20, 'Model building plus deployment.'),
(7, 12, 1500.00, 14, 'Dockerised deployment on AWS/GCP.'),
(8, 3, 1300.00, 15, 'Customer support chatbot.'),
(8, 4, 1100.00, 12, 'Sentiment analysis pipeline.'),
(8, 10, 120.00, 14, 'Cache static assets'),
(9, 5, 2700.00, 30, 'Edge-device object detection.'),
(10, 11, 2900.00, 35, 'Voice assistant with speech recognition.');

-- --------------------------------------------------------

--
-- Table structure for table `freelancer_skills`
--

DROP TABLE IF EXISTS `freelancer_skills`;
CREATE TABLE IF NOT EXISTS `freelancer_skills` (
  `freelancer_id` int NOT NULL,
  `skill_id` int NOT NULL,
  `proficiency` enum('beginner','intermediate','advanced','expert') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'intermediate',
  `years_experience` tinyint UNSIGNED NOT NULL DEFAULT '1',
  PRIMARY KEY (`freelancer_id`,`skill_id`),
  KEY `fk_fs_skill` (`skill_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `freelancer_skills`
--

INSERT INTO `freelancer_skills` (`freelancer_id`, `skill_id`, `proficiency`, `years_experience`) VALUES
(1, 1, 'expert', 6),
(1, 8, 'expert', 4),
(1, 13, 'advanced', 2),
(1, 14, 'expert', 3),
(1, 15, 'advanced', 2),
(2, 1, 'advanced', 6),
(2, 5, 'advanced', 5),
(2, 10, 'expert', 7),
(2, 11, 'expert', 4),
(2, 12, 'advanced', 4),
(3, 1, 'expert', 5),
(3, 2, 'expert', 5),
(3, 3, 'advanced', 3),
(3, 18, 'advanced', 4),
(4, 4, 'expert', 8),
(4, 5, 'expert', 6),
(4, 6, 'advanced', 5),
(5, 1, 'intermediate', 2),
(5, 16, 'expert', 4),
(5, 17, 'expert', 4),
(5, 18, 'expert', 3),
(6, 13, 'expert', 3),
(6, 14, 'expert', 4),
(6, 15, 'intermediate', 1),
(6, 22, 'advanced', 2),
(7, 1, 'advanced', 5),
(7, 20, 'expert', 5),
(7, 21, 'advanced', 3),
(8, 7, 'expert', 5),
(8, 8, 'advanced', 4),
(8, 9, 'expert', 6),
(8, 17, 'intermediate', 1),
(9, 4, 'intermediate', 2),
(9, 10, 'advanced', 3),
(9, 11, 'advanced', 3),
(10, 5, 'advanced', 4),
(10, 19, 'expert', 5);

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
CREATE TABLE IF NOT EXISTS `payments` (
  `payment_id` int NOT NULL AUTO_INCREMENT,
  `assignment_id` int NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `payment_method` enum('card','bank_transfer','paypal','wallet') COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_ref` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','completed','failed','refunded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `paid_at` datetime DEFAULT NULL,
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `uq_payments_ref` (`transaction_ref`),
  KEY `fk_payments_assignment` (`assignment_id`),
  KEY `idx_payments_paid_at` (`paid_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`payment_id`, `assignment_id`, `amount`, `payment_method`, `transaction_ref`, `status`, `notes`, `created_at`, `paid_at`) VALUES
(1, 1, 1500.00, 'card', 'TXN-2026-0001', 'completed', 'Milestone 1 - model prototype', '2026-02-01 10:00:00', '2026-02-01 10:00:00'),
(2, 1, 1500.00, 'card', 'TXN-2026-0002', 'completed', 'Milestone 2 - final delivery', '2026-02-19 10:00:00', '2026-02-19 10:00:00'),
(3, 2, 2500.00, 'bank_transfer', 'TXN-2026-0003', 'completed', 'Full payment', '2026-02-18 12:00:00', '2026-02-18 12:00:00'),
(4, 3, 1000.00, 'paypal', 'TXN-2026-0004', 'completed', 'Advance 50%', '2026-02-10 09:00:00', '2026-02-10 09:00:00'),
(5, 3, 1000.00, 'paypal', 'TXN-2026-0005', 'completed', 'Balance 50%', '2026-03-01 09:00:00', '2026-03-01 09:00:00'),
(6, 4, 1200.00, 'card', 'TXN-2026-0006', 'completed', 'Full payment', '2026-03-02 15:00:00', '2026-03-02 15:00:00'),
(7, 5, 1000.00, 'bank_transfer', 'TXN-2026-0007', 'completed', 'Advance payment', '2026-03-10 11:00:00', '2026-03-10 11:00:00'),
(8, 6, 2000.00, 'bank_transfer', 'TXN-2026-0008', 'completed', 'Milestone 1 - dataset + design', '2026-04-05 11:00:00', '2026-04-05 11:00:00'),
(9, 7, 1000.00, 'wallet', 'TXN-2026-0009', 'completed', 'Full payment', '2026-04-21 10:00:00', '2026-04-21 10:00:00'),
(10, 8, 450.00, 'card', 'TXN-2026-0010', 'completed', 'Full payment', '2026-05-11 18:00:00', '2026-05-11 18:00:00'),
(11, 9, 1300.00, 'card', 'TXN-2026-0011', 'completed', 'Advance 50%', '2026-07-15 10:00:00', '2026-07-15 10:00:00'),
(12, 10, 600.00, 'paypal', 'TXN-2026-0012', 'completed', 'Advance 25%', '2026-08-25 10:00:00', '2026-08-25 10:00:00'),
(13, 10, 800.00, 'paypal', 'TXN-2026-0013', 'pending', 'Milestone 2 - awaiting approval', '2026-11-30 10:00:00', NULL);

--
-- Triggers `payments`
--
DROP TRIGGER IF EXISTS `trg_payments_after_insert`;
DELIMITER $$
CREATE TRIGGER `trg_payments_after_insert` AFTER INSERT ON `payments` FOR EACH ROW BEGIN
    UPDATE assignments
       SET amount_paid = (SELECT IFNULL(SUM(amount), 0) FROM payments
                           WHERE assignment_id = NEW.assignment_id AND status = 'completed')
     WHERE assignment_id = NEW.assignment_id;
END
$$
DELIMITER ;
DROP TRIGGER IF EXISTS `trg_payments_after_update`;
DELIMITER $$
CREATE TRIGGER `trg_payments_after_update` AFTER UPDATE ON `payments` FOR EACH ROW BEGIN
    IF NEW.status <> OLD.status OR NEW.amount <> OLD.amount THEN
        UPDATE assignments
           SET amount_paid = (SELECT IFNULL(SUM(amount), 0) FROM payments
                               WHERE assignment_id = NEW.assignment_id AND status = 'completed')
         WHERE assignment_id = NEW.assignment_id;
    END IF;
END
$$
DELIMITER ;
DROP TRIGGER IF EXISTS `trg_payments_before_insert`;
DELIMITER $$
CREATE TRIGGER `trg_payments_before_insert` BEFORE INSERT ON `payments` FOR EACH ROW BEGIN
    DECLARE v_outstanding DECIMAL(12,2);
    DECLARE v_status VARCHAR(20);

    SELECT outstanding_amount, status INTO v_outstanding, v_status
      FROM assignments WHERE assignment_id = NEW.assignment_id;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Assignment not found.';
    END IF;
    IF v_status = 'cancelled' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot record a payment for a cancelled assignment.';
    END IF;
    IF NEW.status IN ('pending','completed') AND NEW.amount > v_outstanding THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment amount exceeds the outstanding balance.';
    END IF;
    IF NEW.status = 'completed' AND NEW.paid_at IS NULL THEN
        SET NEW.paid_at = NOW();
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `projects`
--

DROP TABLE IF EXISTS `projects`;
CREATE TABLE IF NOT EXISTS `projects` (
  `project_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `category_id` int NOT NULL,
  `service_id` int DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `budget_min` decimal(12,2) NOT NULL,
  `budget_max` decimal(12,2) NOT NULL,
  `deadline` date NOT NULL,
  `status` enum('open','in_progress','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`project_id`),
  KEY `fk_projects_client` (`client_id`),
  KEY `fk_projects_category` (`category_id`),
  KEY `fk_projects_service` (`service_id`),
  KEY `idx_projects_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `projects`
--

INSERT INTO `projects` (`project_id`, `client_id`, `category_id`, `service_id`, `title`, `description`, `budget_min`, `budget_max`, `deadline`, `status`, `created_at`) VALUES
(1, 1, 4, 6, 'Medical X-ray Image Classifier', 'Classify chest X-ray images into normal / pneumonia with explainability heatmaps.', 2000.00, 3500.00, '2026-04-30', 'completed', '2026-01-15 09:00:00'),
(2, 2, 1, 13, 'Product Recommendation Engine', 'Personalised product recommendations for our e-commerce site using purchase history.', 1800.00, 3000.00, '2026-04-15', 'completed', '2026-01-20 10:00:00'),
(3, 3, 1, 1, 'Loan Default Prediction Model', 'Predict probability of loan default from customer and transaction data.', 1500.00, 2500.00, '2026-05-10', 'completed', '2026-02-02 11:00:00'),
(4, 4, 3, 3, 'Customer Support Chatbot', 'A chatbot that answers FAQs for a consulting website and escalates to email.', 800.00, 1500.00, '2026-04-20', 'completed', '2026-02-10 12:00:00'),
(5, 5, 4, 5, 'Crop Disease Detection App', 'Detect common paddy and tea leaf diseases from mobile phone photos.', 2500.00, 4000.00, '2027-01-31', 'in_progress', '2026-03-01 09:30:00'),
(6, 6, 5, 7, 'AI Tutor using LLM', 'An LLM-based tutor that explains O/L maths and science in Sinhala and English.', 3000.00, 5000.00, '2027-02-28', 'in_progress', '2026-03-12 14:00:00'),
(7, 7, 6, 9, 'Delivery Analytics Dashboard', 'Power BI dashboard showing delivery times, delays and driver performance.', 700.00, 1200.00, '2026-05-30', 'completed', '2026-04-05 10:00:00'),
(8, 8, 5, 8, 'AI Generated Marketing Images', 'Generate 50 product lifestyle images for a social media campaign.', 300.00, 600.00, '2026-06-15', 'completed', '2026-05-02 16:00:00'),
(9, 9, 4, 5, 'Number Plate Recognition System', 'Recognise Sri Lankan vehicle number plates at the showroom gate.', 2000.00, 3000.00, '2027-01-15', 'in_progress', '2026-07-08 09:00:00'),
(10, 10, 1, 1, 'Energy Consumption Forecasting', 'Forecast daily electricity demand for the next 30 days using historical data.', 1500.00, 2800.00, '2027-02-10', 'in_progress', '2026-08-18 11:00:00'),
(11, 1, 3, 4, 'Patient Feedback Sentiment Analysis', 'Analyse patient feedback forms and classify sentiment by department.', 900.00, 1500.00, '2027-03-01', 'open', '2026-11-02 10:00:00'),
(12, 3, 9, 12, 'Deploy Fraud Detection Model', 'Containerise our existing fraud model and deploy with monitoring and alerts.', 1200.00, 2000.00, '2027-02-15', 'open', '2026-11-10 09:00:00'),
(13, 2, 6, 10, 'Sales Data Cleaning & EDA', 'Clean three years of sales data and produce an exploratory analysis report.', 400.00, 800.00, '2027-01-20', 'open', '2026-11-20 13:00:00'),
(14, 6, 8, 11, 'Lecture Transcription Voice Tool', 'Transcribe recorded lectures and generate searchable notes.', 2000.00, 3200.00, '2027-03-31', 'open', '2026-11-25 15:00:00'),
(15, 4, 5, 7, 'Legal Document RAG Assistant', 'Question answering over a library of legal documents.', 2500.00, 4000.00, '2026-09-30', 'cancelled', '2026-06-01 10:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `project_requirements`
--

DROP TABLE IF EXISTS `project_requirements`;
CREATE TABLE IF NOT EXISTS `project_requirements` (
  `requirement_id` int NOT NULL AUTO_INCREMENT,
  `project_id` int NOT NULL,
  `requirement_text` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` enum('low','medium','high') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `is_mandatory` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`requirement_id`),
  KEY `fk_pr_project` (`project_id`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `project_requirements`
--

INSERT INTO `project_requirements` (`requirement_id`, `project_id`, `requirement_text`, `priority`, `is_mandatory`) VALUES
(1, 1, 'Minimum 90% accuracy on the provided test set', 'high', 1),
(2, 1, 'Grad-CAM heatmaps for every prediction', 'medium', 1),
(3, 2, 'REST API endpoint returning top-10 products', 'high', 1),
(4, 3, 'Model explainability report using SHAP values', 'high', 1),
(5, 3, 'Handle class imbalance in training data', 'medium', 1),
(6, 4, 'Integrate with existing WordPress website', 'medium', 1),
(7, 5, 'Works offline on Android phones', 'high', 1),
(8, 5, 'Support at least 8 disease classes', 'medium', 1),
(9, 6, 'Bilingual answers (Sinhala and English)', 'high', 1),
(10, 6, 'Content filter for inappropriate prompts', 'high', 1),
(11, 7, 'Automatic daily data refresh', 'medium', 1),
(12, 8, 'Images in 1080x1080 and 1080x1920 sizes', 'low', 0),
(13, 9, 'Process at least 10 frames per second', 'high', 1),
(14, 10, 'Mean absolute percentage error below 8%', 'high', 1),
(15, 11, 'Dashboard of sentiment per hospital department', 'medium', 1),
(16, 12, 'Kubernetes deployment with health checks', 'high', 1),
(17, 13, 'Deliver cleaned dataset in CSV and a PDF report', 'medium', 1),
(18, 14, 'Speaker separation for Q&A sessions', 'low', 0);

-- --------------------------------------------------------

--
-- Table structure for table `project_skills`
--

DROP TABLE IF EXISTS `project_skills`;
CREATE TABLE IF NOT EXISTS `project_skills` (
  `project_id` int NOT NULL,
  `skill_id` int NOT NULL,
  `importance` enum('required','preferred') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'required',
  PRIMARY KEY (`project_id`,`skill_id`),
  KEY `fk_ps_skill` (`skill_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `project_skills`
--

INSERT INTO `project_skills` (`project_id`, `skill_id`, `importance`) VALUES
(1, 5, 'required'),
(1, 10, 'required'),
(1, 12, 'preferred'),
(2, 1, 'required'),
(2, 2, 'required'),
(2, 18, 'preferred'),
(3, 1, 'required'),
(3, 2, 'required'),
(3, 3, 'required'),
(4, 7, 'preferred'),
(4, 8, 'required'),
(5, 5, 'preferred'),
(5, 10, 'required'),
(5, 11, 'required'),
(6, 13, 'required'),
(6, 14, 'preferred'),
(6, 15, 'required'),
(7, 16, 'required'),
(7, 17, 'required'),
(8, 14, 'preferred'),
(8, 22, 'required'),
(9, 10, 'required'),
(9, 11, 'required'),
(10, 2, 'required'),
(10, 18, 'required'),
(11, 7, 'preferred'),
(11, 9, 'required'),
(12, 20, 'required'),
(12, 21, 'preferred'),
(13, 16, 'preferred'),
(13, 18, 'required'),
(14, 19, 'required'),
(15, 13, 'preferred'),
(15, 15, 'required');

-- --------------------------------------------------------

--
-- Table structure for table `proposals`
--

DROP TABLE IF EXISTS `proposals`;
CREATE TABLE IF NOT EXISTS `proposals` (
  `proposal_id` int NOT NULL AUTO_INCREMENT,
  `project_id` int NOT NULL,
  `freelancer_id` int NOT NULL,
  `bid_amount` decimal(12,2) NOT NULL,
  `estimated_days` smallint UNSIGNED NOT NULL,
  `cover_letter` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','accepted','rejected','withdrawn') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `submitted_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`proposal_id`),
  UNIQUE KEY `uq_proposal_once` (`project_id`,`freelancer_id`),
  KEY `fk_proposals_freelancer` (`freelancer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `proposals`
--

INSERT INTO `proposals` (`proposal_id`, `project_id`, `freelancer_id`, `bid_amount`, `estimated_days`, `cover_letter`, `status`, `submitted_at`) VALUES
(1, 1, 2, 3000.00, 30, 'I have built three medical imaging classifiers with Grad-CAM explainability.', 'accepted', '2026-01-17 10:00:00'),
(2, 1, 9, 3200.00, 35, 'Experienced with OpenCV and CNNs, can deliver a robust classifier.', 'rejected', '2026-01-18 11:00:00'),
(3, 2, 3, 2500.00, 25, 'Built recommenders for two e-commerce stores using hybrid filtering.', 'accepted', '2026-01-22 09:00:00'),
(4, 2, 5, 2200.00, 28, 'Strong data skills; I will start with a thorough analysis of your sales data.', 'rejected', '2026-01-23 15:00:00'),
(5, 3, 3, 2000.00, 20, 'Credit-risk modelling is my speciality, including SHAP explanations.', 'accepted', '2026-02-04 10:00:00'),
(6, 3, 5, 1900.00, 22, 'I can build the model and a Power BI view of risk segments.', 'rejected', '2026-02-05 12:00:00'),
(7, 4, 8, 1200.00, 15, 'I build support chatbots with transformer models and human handover.', 'accepted', '2026-02-12 09:00:00'),
(8, 4, 1, 1400.00, 14, 'RAG chatbot specialist - will index your FAQ pages automatically.', 'rejected', '2026-02-12 18:00:00'),
(9, 5, 9, 3500.00, 40, 'I deploy YOLO models on mobile devices for agricultural use cases.', 'accepted', '2026-03-03 10:00:00'),
(10, 5, 2, 3800.00, 38, 'Computer vision expert, previous plant disease project available.', 'rejected', '2026-03-04 11:00:00'),
(11, 6, 6, 4500.00, 45, 'LLM fine-tuning for education with safety guardrails.', 'accepted', '2026-03-14 09:00:00'),
(12, 6, 1, 4200.00, 50, 'Built a bilingual Q&A bot; can extend it into a tutor.', 'rejected', '2026-03-15 10:00:00'),
(13, 7, 5, 1000.00, 12, 'Power BI is my daily tool; will deliver a clean interactive dashboard.', 'accepted', '2026-04-06 10:00:00'),
(14, 8, 6, 450.00, 7, 'Stable Diffusion workflows with brand-consistent styling.', 'accepted', '2026-05-03 09:00:00'),
(15, 9, 2, 2600.00, 30, 'ANPR experience with OCR for local plate formats.', 'accepted', '2026-07-10 10:00:00'),
(16, 9, 9, 2800.00, 28, 'Real-time YOLO plus OCR running on an edge device.', 'rejected', '2026-07-11 14:00:00'),
(17, 10, 4, 2400.00, 30, 'LSTM and Temporal Fusion Transformer forecasting experience.', 'accepted', '2026-08-20 09:00:00'),
(18, 10, 3, 2300.00, 32, 'Gradient boosting and Prophet forecasting with evaluation report.', 'rejected', '2026-08-21 10:00:00'),
(19, 11, 8, 1100.00, 14, 'Sentiment analysis for healthcare feedback is a past project of mine.', 'pending', '2026-11-04 10:00:00'),
(20, 11, 1, 1250.00, 12, 'Transformer-based sentiment with department-level dashboard.', 'pending', '2026-11-05 11:00:00'),
(21, 12, 7, 1600.00, 18, 'MLOps engineer - Kubernetes, Prometheus monitoring and alerts.', 'pending', '2026-11-12 09:00:00'),
(22, 13, 5, 600.00, 7, 'I will clean, document and analyse the sales data within a week.', 'pending', '2026-11-21 10:00:00'),
(23, 13, 3, 650.00, 6, 'Pandas expert, will provide a reproducible notebook.', 'pending', '2026-11-22 12:00:00'),
(24, 14, 10, 2900.00, 35, 'Speech recognition with speaker diarisation.', 'pending', '2026-11-27 09:00:00'),
(25, 14, 4, 3000.00, 30, 'Whisper-based transcription with summarisation.', 'pending', '2026-11-28 10:00:00'),
(26, 14, 8, 2000.00, 14, 'I will do this as soon as possible', 'pending', '2026-12-07 16:44:33');

--
-- Triggers `proposals`
--
DROP TRIGGER IF EXISTS `trg_proposals_before_insert`;
DELIMITER $$
CREATE TRIGGER `trg_proposals_before_insert` BEFORE INSERT ON `proposals` FOR EACH ROW BEGIN
    DECLARE v_status VARCHAR(20);
    SELECT status INTO v_status FROM projects WHERE project_id = NEW.project_id;
    IF v_status IS NULL OR v_status <> 'open' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Proposals can only be submitted for open projects.';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `reviews`
--

DROP TABLE IF EXISTS `reviews`;
CREATE TABLE IF NOT EXISTS `reviews` (
  `review_id` int NOT NULL AUTO_INCREMENT,
  `assignment_id` int NOT NULL,
  `reviewer_user_id` int NOT NULL,
  `reviewee_user_id` int NOT NULL,
  `reviewer_role` enum('client','freelancer') COLLATE utf8mb4_unicode_ci NOT NULL,
  `rating` tinyint UNSIGNED NOT NULL,
  `comment` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`review_id`),
  UNIQUE KEY `uq_review_once` (`assignment_id`,`reviewer_role`),
  KEY `fk_reviews_reviewer` (`reviewer_user_id`),
  KEY `fk_reviews_reviewee` (`reviewee_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reviews`
--

INSERT INTO `reviews` (`review_id`, `assignment_id`, `reviewer_user_id`, `reviewee_user_id`, `reviewer_role`, `rating`, `comment`, `created_at`) VALUES
(1, 1, 14, 5, 'client', 5, 'Excellent accuracy and very clear explainability reports.', '2026-02-20 10:00:00'),
(2, 1, 5, 14, 'freelancer', 5, 'Well prepared dataset and quick feedback from the team.', '2026-02-20 12:00:00'),
(3, 2, 15, 6, 'client', 4, 'Good recommender, slight delay in final documentation.', '2026-02-19 10:00:00'),
(4, 2, 6, 15, 'freelancer', 5, 'Clear requirements and prompt payment.', '2026-02-19 14:00:00'),
(5, 3, 16, 6, 'client', 5, 'Outstanding model with a very useful SHAP report.', '2026-03-02 10:00:00'),
(6, 3, 6, 16, 'freelancer', 4, 'Good client; data access took a few days.', '2026-03-02 15:00:00'),
(7, 4, 17, 11, 'client', 4, 'Chatbot works well, needed a couple of revisions.', '2026-03-03 09:00:00'),
(8, 4, 11, 17, 'freelancer', 5, 'Friendly and responsive client.', '2026-03-03 11:00:00'),
(9, 7, 20, 8, 'client', 5, 'Dashboard is exactly what management wanted.', '2026-04-22 10:00:00'),
(10, 7, 8, 20, 'freelancer', 4, 'Requirements changed mid-way but handled professionally.', '2026-04-22 16:00:00'),
(11, 8, 21, 9, 'client', 3, 'Nice images but some did not match the brand colours.', '2026-05-12 10:00:00'),
(12, 8, 9, 21, 'freelancer', 4, 'Paid on time, feedback could be more specific.', '2026-05-12 13:00:00');

--
-- Triggers `reviews`
--
DROP TRIGGER IF EXISTS `trg_reviews_after_insert`;
DELIMITER $$
CREATE TRIGGER `trg_reviews_after_insert` AFTER INSERT ON `reviews` FOR EACH ROW BEGIN
    DECLARE v_freelancer INT;
    IF NEW.reviewer_role = 'client' THEN
        SELECT freelancer_id INTO v_freelancer
          FROM assignments WHERE assignment_id = NEW.assignment_id;
        UPDATE freelancers
           SET avg_rating = fn_freelancer_rating(v_freelancer)
         WHERE freelancer_id = v_freelancer;
    END IF;
END
$$
DELIMITER ;
DROP TRIGGER IF EXISTS `trg_reviews_before_insert`;
DELIMITER $$
CREATE TRIGGER `trg_reviews_before_insert` BEFORE INSERT ON `reviews` FOR EACH ROW BEGIN
    DECLARE v_status VARCHAR(20);
    SELECT status INTO v_status FROM assignments WHERE assignment_id = NEW.assignment_id;
    IF v_status IS NULL OR v_status <> 'completed' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Reviews are allowed only for completed assignments.';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `skills`
--

DROP TABLE IF EXISTS `skills`;
CREATE TABLE IF NOT EXISTS `skills` (
  `skill_id` int NOT NULL AUTO_INCREMENT,
  `category_id` int NOT NULL,
  `skill_name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`skill_id`),
  UNIQUE KEY `uq_skills_name` (`skill_name`),
  KEY `fk_skills_category` (`category_id`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `skills`
--

INSERT INTO `skills` (`skill_id`, `category_id`, `skill_name`, `description`) VALUES
(1, 1, 'Python', 'Core programming language for AI.'),
(2, 1, 'Scikit-learn', 'Classical ML algorithms library.'),
(3, 1, 'XGBoost', 'Gradient boosting for tabular data.'),
(4, 2, 'TensorFlow', 'Deep learning framework by Google.'),
(5, 2, 'PyTorch', 'Deep learning framework by Meta.'),
(6, 2, 'Keras', 'High level neural network API.'),
(7, 3, 'spaCy', 'Industrial NLP library.'),
(8, 3, 'Hugging Face Transformers', 'Pre-trained transformer models.'),
(9, 3, 'Sentiment Analysis', 'Opinion and emotion detection in text.'),
(10, 4, 'OpenCV', 'Computer vision library.'),
(11, 4, 'YOLO Object Detection', 'Real-time object detection models.'),
(12, 4, 'Image Segmentation', 'Pixel-level image labelling.'),
(13, 5, 'LLM Fine-tuning', 'Adapting large language models to a domain.'),
(14, 5, 'Prompt Engineering', 'Designing effective prompts for LLMs.'),
(15, 5, 'RAG Systems', 'Retrieval augmented generation pipelines.'),
(16, 6, 'SQL', 'Querying relational databases.'),
(17, 6, 'Power BI', 'Business intelligence dashboards.'),
(18, 6, 'Pandas', 'Data manipulation in Python.'),
(19, 8, 'Speech Recognition', 'Converting speech to text.'),
(20, 9, 'Docker & Kubernetes', 'Containerisation and orchestration.'),
(21, 9, 'MLflow', 'Experiment tracking and model registry.'),
(22, 5, 'Stable Diffusion', 'Text-to-image generation.');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `user_id` int NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` enum('admin','manager','client','freelancer') COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('active','suspended') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_login` datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `full_name`, `email`, `password_hash`, `phone`, `role`, `status`, `created_at`, `last_login`) VALUES
(1, 'Admin User', 'admin@aifreelance.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0771000001', 'admin', 'active', '2026-01-01 09:00:00', '2026-12-09 11:15:50'),
(2, 'Support Admin', 'support@aifreelance.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0771000002', 'admin', 'active', '2026-01-01 09:10:00', NULL),
(3, 'Platform Manager', 'manager@aifreelance.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0771000003', 'manager', 'active', '2026-01-01 09:20:00', '2026-12-08 21:16:52'),
(4, 'Nimal Perera', 'nimal@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000004', 'freelancer', 'active', '2026-01-05 10:00:00', NULL),
(5, 'Ayesha Khan', 'ayesha@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000005', 'freelancer', 'active', '2026-01-06 10:00:00', NULL),
(6, 'Daniel Silva', 'daniel@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000006', 'freelancer', 'active', '2026-01-07 10:00:00', '2026-12-07 21:49:05'),
(7, 'Priya Raman', 'priya@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000007', 'freelancer', 'active', '2026-01-08 10:00:00', NULL),
(8, 'Kasun Jayawardena', 'kasun@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000008', 'freelancer', 'active', '2026-01-09 10:00:00', NULL),
(9, 'Sofia Martinez', 'sofia@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000009', 'freelancer', 'active', '2026-01-10 10:00:00', NULL),
(10, 'Ravi Fernando', 'ravi@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000010', 'freelancer', 'active', '2026-01-11 10:00:00', NULL),
(11, 'Emily block', 'emily@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000011', 'freelancer', 'active', '2026-01-12 10:00:00', '2026-12-07 16:43:56'),
(12, 'Tharindu Wickramasinghe', 'tharindu@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000012', 'freelancer', 'active', '2026-01-13 10:00:00', NULL),
(13, 'Liam Walker', 'liam@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0772000013', 'freelancer', 'suspended', '2026-01-14 10:00:00', NULL),
(14, 'Dr. Shalini de Mel', 'shalini@medicare.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0113000014', 'client', 'active', '2026-01-05 11:00:00', '2026-12-07 21:48:39'),
(15, 'Ruwan Bandara', 'ruwan@retailhub.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0113000015', 'client', 'active', '2026-01-06 11:00:00', NULL),
(16, 'Malik Hassan', 'malik@finedge.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0113000016', 'client', 'active', '2026-01-07 11:00:00', NULL),
(17, 'John Smith', 'john.smith@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0773000017', 'client', 'active', '2026-01-08 11:00:00', NULL),
(18, 'Chamari Senanayake', 'chamari@agrotech.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0113000018', 'client', 'active', '2026-01-09 11:00:00', NULL),
(19, 'Kevin Brown', 'kevin@edusmart.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0113000019', 'client', 'active', '2026-01-10 11:00:00', NULL),
(20, 'Dilshan Kumara', 'dilshan@logitrack.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0113000020', 'client', 'active', '2026-01-11 11:00:00', NULL),
(21, 'Sarah Johnson', 'sarah.j@example.com', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0773000021', 'client', 'active', '2026-01-12 11:00:00', NULL),
(22, 'Asanka Rathnayake', 'asanka@cityauto.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0113000022', 'client', 'active', '2026-01-13 11:00:00', NULL),
(23, 'Nadeesha Gunawardena', 'nadeesha@greenenergy.lk', '$2y$10$XC/xf.sZI9uPxEME.xLdhe3ZBOcTCn3t2B8exKO3jE1qVP1yUT2N6', '0113000023', 'client', 'active', '2026-01-14 11:00:00', NULL),
(24, 'arosha', 'arosha1234@gmail.com', '$2y$12$RUbhCPC.Mo1/ru5Z72yxZeleCvDDoROc7fyrC0WP0dsGFWmHeMTe.', '0779007508', 'manager', 'active', '2026-12-08 15:16:35', NULL);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vw_ai_service_report`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vw_ai_service_report`;
CREATE TABLE IF NOT EXISTS `vw_ai_service_report` (
`category_id` int
,`category_name` varchar(80)
,`services_count` bigint
,`skills_count` bigint
,`freelancers_offering` bigint
,`total_projects` bigint
,`open_projects` bigint
,`completed_projects` bigint
,`total_revenue` decimal(34,2)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vw_client_project_summary`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vw_client_project_summary`;
CREATE TABLE IF NOT EXISTS `vw_client_project_summary` (
`client_id` int
,`user_id` int
,`contact_name` varchar(100)
,`email` varchar(120)
,`client_name` varchar(150)
,`client_type` enum('individual','organization')
,`industry` varchar(80)
,`total_projects` bigint
,`open_projects` decimal(23,0)
,`in_progress_projects` decimal(23,0)
,`completed_projects` decimal(23,0)
,`cancelled_projects` decimal(23,0)
,`total_spent` decimal(34,2)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vw_freelancer_project_summary`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vw_freelancer_project_summary`;
CREATE TABLE IF NOT EXISTS `vw_freelancer_project_summary` (
`freelancer_id` int
,`user_id` int
,`full_name` varchar(100)
,`email` varchar(120)
,`account_status` enum('active','suspended')
,`headline` varchar(150)
,`country` varchar(60)
,`hourly_rate` decimal(10,2)
,`availability` enum('available','busy','unavailable')
,`avg_rating` decimal(3,2)
,`skill_count` bigint
,`total_proposals` bigint
,`accepted_proposals` bigint
,`active_projects` bigint
,`completed_projects` bigint
,`total_contract_value` decimal(34,2)
,`net_earnings` decimal(12,2)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vw_open_projects`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vw_open_projects`;
CREATE TABLE IF NOT EXISTS `vw_open_projects` (
`project_id` int
,`title` varchar(150)
,`description` text
,`budget_min` decimal(12,2)
,`budget_max` decimal(12,2)
,`deadline` date
,`created_at` datetime
,`category_id` int
,`category_name` varchar(80)
,`service_name` varchar(120)
,`client_id` int
,`client_name` varchar(150)
,`proposal_count` bigint
,`required_skills` text
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vw_project_payment_summary`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vw_project_payment_summary`;
CREATE TABLE IF NOT EXISTS `vw_project_payment_summary` (
`assignment_id` int
,`project_id` int
,`title` varchar(150)
,`project_status` enum('open','in_progress','completed','cancelled')
,`client_id` int
,`client_name` varchar(150)
,`freelancer_id` int
,`freelancer_name` varchar(100)
,`agreed_amount` decimal(12,2)
,`platform_fee` decimal(12,2)
,`amount_paid` decimal(12,2)
,`outstanding_amount` decimal(12,2)
,`payment_status` enum('unpaid','partial','paid')
,`assignment_status` enum('active','completed','cancelled')
,`progress` tinyint unsigned
,`start_date` date
,`due_date` date
,`payment_count` bigint
,`last_payment_at` datetime
);

-- --------------------------------------------------------

--
-- Structure for view `vw_ai_service_report`
--
DROP TABLE IF EXISTS `vw_ai_service_report`;

DROP VIEW IF EXISTS `vw_ai_service_report`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vw_ai_service_report`  AS SELECT `cat`.`category_id` AS `category_id`, `cat`.`name` AS `category_name`, (select count(0) from `ai_services` `s` where (`s`.`category_id` = `cat`.`category_id`)) AS `services_count`, (select count(0) from `skills` `sk` where (`sk`.`category_id` = `cat`.`category_id`)) AS `skills_count`, (select count(distinct `fsv`.`freelancer_id`) from (`freelancer_services` `fsv` join `ai_services` `s` on((`s`.`service_id` = `fsv`.`service_id`))) where (`s`.`category_id` = `cat`.`category_id`)) AS `freelancers_offering`, (select count(0) from `projects` `p` where (`p`.`category_id` = `cat`.`category_id`)) AS `total_projects`, (select count(0) from `projects` `p` where ((`p`.`category_id` = `cat`.`category_id`) and (`p`.`status` = 'open'))) AS `open_projects`, (select count(0) from `projects` `p` where ((`p`.`category_id` = `cat`.`category_id`) and (`p`.`status` = 'completed'))) AS `completed_projects`, (select ifnull(sum(`pay`.`amount`),0) from ((`payments` `pay` join `assignments` `a` on((`a`.`assignment_id` = `pay`.`assignment_id`))) join `projects` `p` on((`p`.`project_id` = `a`.`project_id`))) where ((`p`.`category_id` = `cat`.`category_id`) and (`pay`.`status` = 'completed'))) AS `total_revenue` FROM `ai_categories` AS `cat` ;

-- --------------------------------------------------------

--
-- Structure for view `vw_client_project_summary`
--
DROP TABLE IF EXISTS `vw_client_project_summary`;

DROP VIEW IF EXISTS `vw_client_project_summary`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vw_client_project_summary`  AS SELECT `c`.`client_id` AS `client_id`, `u`.`user_id` AS `user_id`, `u`.`full_name` AS `contact_name`, `u`.`email` AS `email`, coalesce(`c`.`organization_name`,`u`.`full_name`) AS `client_name`, `c`.`client_type` AS `client_type`, `c`.`industry` AS `industry`, count(`p`.`project_id`) AS `total_projects`, coalesce(sum((`p`.`status` = 'open')),0) AS `open_projects`, coalesce(sum((`p`.`status` = 'in_progress')),0) AS `in_progress_projects`, coalesce(sum((`p`.`status` = 'completed')),0) AS `completed_projects`, coalesce(sum((`p`.`status` = 'cancelled')),0) AS `cancelled_projects`, (select ifnull(sum(`pay`.`amount`),0) from ((`payments` `pay` join `assignments` `a` on((`a`.`assignment_id` = `pay`.`assignment_id`))) join `projects` `p2` on((`p2`.`project_id` = `a`.`project_id`))) where ((`p2`.`client_id` = `c`.`client_id`) and (`pay`.`status` = 'completed'))) AS `total_spent` FROM ((`clients` `c` join `users` `u` on((`u`.`user_id` = `c`.`user_id`))) left join `projects` `p` on((`p`.`client_id` = `c`.`client_id`))) GROUP BY `c`.`client_id`, `u`.`user_id`, `u`.`full_name`, `u`.`email`, `c`.`organization_name`, `c`.`client_type`, `c`.`industry` ;

-- --------------------------------------------------------

--
-- Structure for view `vw_freelancer_project_summary`
--
DROP TABLE IF EXISTS `vw_freelancer_project_summary`;

DROP VIEW IF EXISTS `vw_freelancer_project_summary`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vw_freelancer_project_summary`  AS SELECT `f`.`freelancer_id` AS `freelancer_id`, `u`.`user_id` AS `user_id`, `u`.`full_name` AS `full_name`, `u`.`email` AS `email`, `u`.`status` AS `account_status`, `f`.`headline` AS `headline`, `f`.`country` AS `country`, `f`.`hourly_rate` AS `hourly_rate`, `f`.`availability` AS `availability`, `f`.`avg_rating` AS `avg_rating`, (select count(0) from `freelancer_skills` `fs` where (`fs`.`freelancer_id` = `f`.`freelancer_id`)) AS `skill_count`, (select count(0) from `proposals` `p` where (`p`.`freelancer_id` = `f`.`freelancer_id`)) AS `total_proposals`, (select count(0) from `proposals` `p` where ((`p`.`freelancer_id` = `f`.`freelancer_id`) and (`p`.`status` = 'accepted'))) AS `accepted_proposals`, (select count(0) from `assignments` `a` where ((`a`.`freelancer_id` = `f`.`freelancer_id`) and (`a`.`status` = 'active'))) AS `active_projects`, (select count(0) from `assignments` `a` where ((`a`.`freelancer_id` = `f`.`freelancer_id`) and (`a`.`status` = 'completed'))) AS `completed_projects`, (select ifnull(sum(`a`.`agreed_amount`),0) from `assignments` `a` where ((`a`.`freelancer_id` = `f`.`freelancer_id`) and (`a`.`status` <> 'cancelled'))) AS `total_contract_value`, `fn_freelancer_earnings`(`f`.`freelancer_id`) AS `net_earnings` FROM (`freelancers` `f` join `users` `u` on((`u`.`user_id` = `f`.`user_id`))) ;

-- --------------------------------------------------------

--
-- Structure for view `vw_open_projects`
--
DROP TABLE IF EXISTS `vw_open_projects`;

DROP VIEW IF EXISTS `vw_open_projects`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vw_open_projects`  AS SELECT `p`.`project_id` AS `project_id`, `p`.`title` AS `title`, `p`.`description` AS `description`, `p`.`budget_min` AS `budget_min`, `p`.`budget_max` AS `budget_max`, `p`.`deadline` AS `deadline`, `p`.`created_at` AS `created_at`, `p`.`category_id` AS `category_id`, `cat`.`name` AS `category_name`, `s`.`service_name` AS `service_name`, `c`.`client_id` AS `client_id`, coalesce(`c`.`organization_name`,`u`.`full_name`) AS `client_name`, (select count(0) from `proposals` `pr` where (`pr`.`project_id` = `p`.`project_id`)) AS `proposal_count`, (select group_concat(`sk`.`skill_name` order by `sk`.`skill_name` ASC separator ', ') from (`project_skills` `ps` join `skills` `sk` on((`sk`.`skill_id` = `ps`.`skill_id`))) where (`ps`.`project_id` = `p`.`project_id`)) AS `required_skills` FROM ((((`projects` `p` join `ai_categories` `cat` on((`cat`.`category_id` = `p`.`category_id`))) left join `ai_services` `s` on((`s`.`service_id` = `p`.`service_id`))) join `clients` `c` on((`c`.`client_id` = `p`.`client_id`))) join `users` `u` on((`u`.`user_id` = `c`.`user_id`))) WHERE (`p`.`status` = 'open') ;

-- --------------------------------------------------------

--
-- Structure for view `vw_project_payment_summary`
--
DROP TABLE IF EXISTS `vw_project_payment_summary`;

DROP VIEW IF EXISTS `vw_project_payment_summary`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vw_project_payment_summary`  AS SELECT `a`.`assignment_id` AS `assignment_id`, `p`.`project_id` AS `project_id`, `p`.`title` AS `title`, `p`.`status` AS `project_status`, `c`.`client_id` AS `client_id`, coalesce(`c`.`organization_name`,`cu`.`full_name`) AS `client_name`, `f`.`freelancer_id` AS `freelancer_id`, `fu`.`full_name` AS `freelancer_name`, `a`.`agreed_amount` AS `agreed_amount`, `a`.`platform_fee` AS `platform_fee`, `a`.`amount_paid` AS `amount_paid`, `a`.`outstanding_amount` AS `outstanding_amount`, `a`.`payment_status` AS `payment_status`, `a`.`status` AS `assignment_status`, `a`.`progress` AS `progress`, `a`.`start_date` AS `start_date`, `a`.`due_date` AS `due_date`, (select count(0) from `payments` `x` where ((`x`.`assignment_id` = `a`.`assignment_id`) and (`x`.`status` = 'completed'))) AS `payment_count`, (select max(`x`.`paid_at`) from `payments` `x` where ((`x`.`assignment_id` = `a`.`assignment_id`) and (`x`.`status` = 'completed'))) AS `last_payment_at` FROM (((((`assignments` `a` join `projects` `p` on((`p`.`project_id` = `a`.`project_id`))) join `clients` `c` on((`c`.`client_id` = `p`.`client_id`))) join `users` `cu` on((`cu`.`user_id` = `c`.`user_id`))) join `freelancers` `f` on((`f`.`freelancer_id` = `a`.`freelancer_id`))) join `users` `fu` on((`fu`.`user_id` = `f`.`user_id`))) ;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `ai_services`
--
ALTER TABLE `ai_services`
  ADD CONSTRAINT `fk_services_category` FOREIGN KEY (`category_id`) REFERENCES `ai_categories` (`category_id`) ON UPDATE CASCADE;

--
-- Constraints for table `assignments`
--
ALTER TABLE `assignments`
  ADD CONSTRAINT `fk_assignments_freelancer` FOREIGN KEY (`freelancer_id`) REFERENCES `freelancers` (`freelancer_id`),
  ADD CONSTRAINT `fk_assignments_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_assignments_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `proposals` (`proposal_id`);

--
-- Constraints for table `clients`
--
ALTER TABLE `clients`
  ADD CONSTRAINT `fk_clients_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `complaints`
--
ALTER TABLE `complaints`
  ADD CONSTRAINT `fk_complaints_handler` FOREIGN KEY (`handled_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_complaints_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_complaints_raised` FOREIGN KEY (`raised_by`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `freelancers`
--
ALTER TABLE `freelancers`
  ADD CONSTRAINT `fk_freelancers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `freelancer_services`
--
ALTER TABLE `freelancer_services`
  ADD CONSTRAINT `fk_fsv_freelancer` FOREIGN KEY (`freelancer_id`) REFERENCES `freelancers` (`freelancer_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fsv_service` FOREIGN KEY (`service_id`) REFERENCES `ai_services` (`service_id`) ON DELETE CASCADE;

--
-- Constraints for table `freelancer_skills`
--
ALTER TABLE `freelancer_skills`
  ADD CONSTRAINT `fk_fs_freelancer` FOREIGN KEY (`freelancer_id`) REFERENCES `freelancers` (`freelancer_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fs_skill` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`skill_id`) ON DELETE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `assignments` (`assignment_id`);

--
-- Constraints for table `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `fk_projects_category` FOREIGN KEY (`category_id`) REFERENCES `ai_categories` (`category_id`),
  ADD CONSTRAINT `fk_projects_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_projects_service` FOREIGN KEY (`service_id`) REFERENCES `ai_services` (`service_id`) ON DELETE SET NULL;

--
-- Constraints for table `project_requirements`
--
ALTER TABLE `project_requirements`
  ADD CONSTRAINT `fk_pr_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE;

--
-- Constraints for table `project_skills`
--
ALTER TABLE `project_skills`
  ADD CONSTRAINT `fk_ps_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ps_skill` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`skill_id`) ON DELETE CASCADE;

--
-- Constraints for table `proposals`
--
ALTER TABLE `proposals`
  ADD CONSTRAINT `fk_proposals_freelancer` FOREIGN KEY (`freelancer_id`) REFERENCES `freelancers` (`freelancer_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_proposals_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE;

--
-- Constraints for table `reviews`
--
ALTER TABLE `reviews`
  ADD CONSTRAINT `fk_reviews_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `assignments` (`assignment_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_reviews_reviewee` FOREIGN KEY (`reviewee_user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_reviews_reviewer` FOREIGN KEY (`reviewer_user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `skills`
--
ALTER TABLE `skills`
  ADD CONSTRAINT `fk_skills_category` FOREIGN KEY (`category_id`) REFERENCES `ai_categories` (`category_id`) ON UPDATE CASCADE;
COMMIT;

SET FOREIGN_KEY_CHECKS = 1;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

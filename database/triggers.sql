-- database/triggers.sql

USE diu_lost_find;

DELIMITER //

-- Trigger for new claim
CREATE TRIGGER trg_new_claim_log 
AFTER INSERT ON claims
FOR EACH ROW 
BEGIN
    INSERT INTO activity_log (user_id, action, table_name, record_id, new_value)
    VALUES (NEW.claimant_id, 'CREATE', 'claims', NEW.id, 
            CONCAT('Claim created for item_id: ', NEW.item_id));
END//

-- Trigger for claim status change
CREATE TRIGGER trg_claim_status_change 
AFTER UPDATE ON claims
FOR EACH ROW 
BEGIN
    IF OLD.status != NEW.status THEN
        INSERT INTO activity_log (user_id, action, table_name, record_id, old_value, new_value)
        VALUES (NEW.claimant_id, 'UPDATE_STATUS', 'claims', NEW.id, 
                OLD.status, NEW.status);
    END IF;
END//

-- Trigger for auto OTP generation after claim approval
CREATE TRIGGER trg_after_claim_approved 
AFTER UPDATE ON claims
FOR EACH ROW 
BEGIN
    DECLARE v_otp VARCHAR(6);
    
    IF OLD.status = 'pending' AND NEW.status = 'approved' THEN
        -- Generate random 6-digit OTP
        SET v_otp = LPAD(FLOOR(RAND() * 1000000), 6, '0');
        
        -- Insert OTP record with 48 hour expiry and 0 attempts
        INSERT INTO otp_verification (claim_id, otp_code, expires_at, attempts)
        VALUES (NEW.id, v_otp, DATE_ADD(NOW(), INTERVAL 48 HOUR), 0);
        
        -- Log OTP generation
        INSERT INTO activity_log (action, table_name, record_id, new_value)
        VALUES ('GENERATE_OTP', 'otp_verification', NEW.id, 
                CONCAT('OTP generated for claim_id: ', NEW.id));
    END IF;
END//

DELIMITER ;
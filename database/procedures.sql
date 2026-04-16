-- database/procedures.sql

USE diu_lost_find;

DELIMITER //

-- Procedure to approve item
CREATE PROCEDURE sp_approve_item(
    IN p_item_id INT,
    IN p_admin_id INT,
    IN p_notes TEXT
)
BEGIN
    DECLARE v_old_status VARCHAR(20);
    
    -- Start transaction
    START TRANSACTION;
    
    -- Get current status
    SELECT status INTO v_old_status FROM items WHERE id = p_item_id;
    
    -- Update item status
    UPDATE items 
    SET status = 'approved', 
        admin_notes = p_notes,
        updated_at = NOW()
    WHERE id = p_item_id;
    
    -- Log the action
    INSERT INTO activity_log (user_id, action, table_name, record_id, old_value, new_value)
    VALUES (p_admin_id, 'APPROVE_ITEM', 'items', p_item_id, v_old_status, 'approved');
    
    COMMIT;
    
    SELECT 'Item approved successfully' AS message;
END//

-- Procedure to verify OTP and complete claim
CREATE PROCEDURE sp_verify_otp(
    IN p_claim_id INT,
    IN p_otp_code VARCHAR(6)
)
BEGIN
    DECLARE v_otp_id INT;
    DECLARE v_stored_otp VARCHAR(6);
    DECLARE v_expires_at TIMESTAMP;
    DECLARE v_attempts INT;
    DECLARE v_verified_at TIMESTAMP;
    DECLARE v_item_id INT;
    DECLARE v_claim_status VARCHAR(20);
    
    -- Start transaction
    START TRANSACTION;
    
    -- Get OTP details
    SELECT id, otp_code, expires_at, attempts, verified_at
    INTO v_otp_id, v_stored_otp, v_expires_at, v_attempts, v_verified_at
    FROM otp_verification 
    WHERE claim_id = p_claim_id
    ORDER BY generated_at DESC
    LIMIT 1;
    
    -- Get claim status and item_id
    SELECT status, item_id INTO v_claim_status, v_item_id
    FROM claims WHERE id = p_claim_id;
    
    -- Check if claim is in approved state
    IF v_claim_status != 'approved' THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Claim is not in approved state';
    END IF;
    
    -- Check if already verified
    IF v_verified_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'OTP already verified';
    END IF;
    
    -- Check attempts
    IF v_attempts >= 5 THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Maximum attempts exceeded';
    END IF;
    
    -- Check expiry
    IF v_expires_at < NOW() THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'OTP has expired';
    END IF;
    
    -- Verify OTP
    IF v_stored_otp = p_otp_code THEN
        -- Mark OTP as verified
        UPDATE otp_verification 
        SET verified_at = NOW()
        WHERE id = v_otp_id;
        
        -- Update claim status to completed
        UPDATE claims 
        SET status = 'completed',
            approved_at = NOW()
        WHERE id = p_claim_id;
        
        -- Update item status to closed
        UPDATE items 
        SET status = 'closed',
            updated_at = NOW()
        WHERE id = v_item_id;
        
        -- Log success
        INSERT INTO activity_log (action, table_name, record_id, new_value)
        VALUES ('VERIFY_OTP_SUCCESS', 'claims', p_claim_id, 
                CONCAT('OTP verified successfully for claim_id: ', p_claim_id));
        
        SELECT 'OTP verified successfully' AS message, 
               'success' AS status,
               v_item_id AS item_id;
    ELSE
        -- Increment attempts
        UPDATE otp_verification 
        SET attempts = attempts + 1
        WHERE id = v_otp_id;
        
        -- Log failure
        INSERT INTO activity_log (action, table_name, record_id, new_value)
        VALUES ('VERIFY_OTP_FAILED', 'claims', p_claim_id, 
                CONCAT('Failed OTP attempt ', v_attempts + 1, ' for claim_id: ', p_claim_id));
        
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Invalid OTP code';
    END IF;
    
    COMMIT;
END//

DELIMITER ;
-- database/views.sql

USE diu_lost_find;

-- View for open items with user details
CREATE OR REPLACE VIEW vw_open_items AS
SELECT 
    i.id,
    i.type,
    i.title,
    i.description,
    i.location,
    i.date,
    i.image,
    i.status,
    i.created_at,
    c.name AS category_name,
    u.id AS user_id,
    u.name AS user_name,
    u.email AS user_email,
    u.phone AS user_phone,
    DATEDIFF(NOW(), i.date) AS days_ago
FROM items i
JOIN item_categories c ON i.category_id = c.id
JOIN users u ON i.user_id = u.id
WHERE i.status = 'approved'
ORDER BY i.created_at DESC;

-- View for pending claims with details
CREATE OR REPLACE VIEW vw_pending_claims AS
SELECT 
    cl.id AS claim_id,
    cl.description AS claim_description,
    cl.proof_image,
    cl.contact_info,
    cl.status AS claim_status,
    cl.created_at AS claim_date,
    i.id AS item_id,
    i.title AS item_title,
    i.type AS item_type,
    i.location AS item_location,
    i.date AS item_date,
    c.name AS category_name,
    claimant.id AS claimant_id,
    claimant.name AS claimant_name,
    claimant.email AS claimant_email,
    claimant.phone AS claimant_phone,
    owner.id AS owner_id,
    owner.name AS owner_name,
    owner.email AS owner_email,
    owner.phone AS owner_phone
FROM claims cl
JOIN items i ON cl.item_id = i.id
JOIN item_categories c ON i.category_id = c.id
JOIN users claimant ON cl.claimant_id = claimant.id
JOIN users owner ON i.user_id = owner.id
WHERE cl.status = 'pending'
ORDER BY cl.created_at ASC;
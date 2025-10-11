-- Add contract_document_path column to tenants table
-- This allows storing the path to uploaded lease contract documents

ALTER TABLE `tenants` 
ADD COLUMN `contract_document_path` varchar(500) DEFAULT NULL AFTER `id_document_path`;

-- Add index for better performance when querying by contract document
ALTER TABLE `tenants` 
ADD INDEX `idx_contract_document_path` (`contract_document_path`);

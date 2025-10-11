-- Migration: Add meter fields to units table
-- Description: Adds electricity_meter_no and water_meter_no columns to the units table

-- Add electricity meter number column
ALTER TABLE units 
ADD COLUMN electricity_meter_no VARCHAR(50) DEFAULT NULL 
COMMENT 'Electricity meter number for the unit';

-- Add water meter number column  
ALTER TABLE units 
ADD COLUMN water_meter_no VARCHAR(50) DEFAULT NULL 
COMMENT 'Water meter number for the unit';

-- Add indexes for better performance when searching by meter numbers
CREATE INDEX idx_units_electricity_meter ON units(electricity_meter_no);
CREATE INDEX idx_units_water_meter ON units(water_meter_no);

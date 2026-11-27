USE retention_system;

SET @intervention_type_definition = 'ENUM(''written_exam'',''actual_oral_examination'',''question_answer'',''case_study_feasibility_study'',''uaqtea_tesda'',''tes'',''tdp'',''merit_scholarship'',''coco_levy_scholarship'',''sm_scholarship'',''dost_scholarship'',''tingog_scholarship'',''lgu_scholarship'',''dswd_scholarship'') NOT NULL DEFAULT ''written_exam''';

SELECT IF(
	EXISTS (
		SELECT 1
		FROM information_schema.COLUMNS
		WHERE TABLE_SCHEMA = DATABASE()
		  AND TABLE_NAME = 'interventions'
		  AND COLUMN_NAME = 'type'
	),
	CONCAT('ALTER TABLE interventions MODIFY COLUMN type ', @intervention_type_definition),
	CONCAT('ALTER TABLE interventions ADD COLUMN type ', @intervention_type_definition, ' AFTER notes')
) INTO @intervention_type_sql;

PREPARE intervention_type_statement FROM @intervention_type_sql;
EXECUTE intervention_type_statement;
DEALLOCATE PREPARE intervention_type_statement;

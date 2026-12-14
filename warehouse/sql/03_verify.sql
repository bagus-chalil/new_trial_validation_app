-- GENERATED. Row-count check: source (fdw) vs raw.

-- Run each statement separately (Ctrl+Enter on each).
-- 1) Summary: expect tables_checked = 129 and tables_mismatch = 0.
SELECT count(*) AS tables_checked, count(*) FILTER (WHERE src <> raw_rows) AS tables_mismatch
FROM (
SELECT 'raw.trial__activity_logs' AS tbl, (SELECT count(*) FROM fdw_trial."activity_logs") AS src, (SELECT count(*) FROM raw.trial__activity_logs) AS raw_rows
UNION ALL
SELECT 'raw.trial__audit_logs' AS tbl, (SELECT count(*) FROM fdw_trial."audit_logs") AS src, (SELECT count(*) FROM raw.trial__audit_logs) AS raw_rows
UNION ALL
SELECT 'raw.trial__line_configuration_lane_users' AS tbl, (SELECT count(*) FROM fdw_trial."line_configuration_lane_users") AS src, (SELECT count(*) FROM raw.trial__line_configuration_lane_users) AS raw_rows
UNION ALL
SELECT 'raw.trial__line_configuration_lanes' AS tbl, (SELECT count(*) FROM fdw_trial."line_configuration_lanes") AS src, (SELECT count(*) FROM raw.trial__line_configuration_lanes) AS raw_rows
UNION ALL
SELECT 'raw.trial__master_options' AS tbl, (SELECT count(*) FROM fdw_trial."master_options") AS src, (SELECT count(*) FROM raw.trial__master_options) AS raw_rows
UNION ALL
SELECT 'raw.trial__mc_equipment' AS tbl, (SELECT count(*) FROM fdw_trial."mc_equipment") AS src, (SELECT count(*) FROM raw.trial__mc_equipment) AS raw_rows
UNION ALL
SELECT 'raw.trial__mc_lines' AS tbl, (SELECT count(*) FROM fdw_trial."mc_lines") AS src, (SELECT count(*) FROM raw.trial__mc_lines) AS raw_rows
UNION ALL
SELECT 'raw.trial__mc_option_maps' AS tbl, (SELECT count(*) FROM fdw_trial."mc_option_maps") AS src, (SELECT count(*) FROM raw.trial__mc_option_maps) AS raw_rows
UNION ALL
SELECT 'raw.trial__mc_plants' AS tbl, (SELECT count(*) FROM fdw_trial."mc_plants") AS src, (SELECT count(*) FROM raw.trial__mc_plants) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_brands' AS tbl, (SELECT count(*) FROM fdw_trial."md_brands") AS src, (SELECT count(*) FROM raw.trial__md_brands) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_bulks' AS tbl, (SELECT count(*) FROM fdw_trial."md_bulks") AS src, (SELECT count(*) FROM raw.trial__md_bulks) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_change_logs' AS tbl, (SELECT count(*) FROM fdw_trial."md_change_logs") AS src, (SELECT count(*) FROM raw.trial__md_change_logs) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_customers' AS tbl, (SELECT count(*) FROM fdw_trial."md_customers") AS src, (SELECT count(*) FROM raw.trial__md_customers) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_fg_bulks' AS tbl, (SELECT count(*) FROM fdw_trial."md_fg_bulks") AS src, (SELECT count(*) FROM raw.trial__md_fg_bulks) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_fg_packaging_materials' AS tbl, (SELECT count(*) FROM fdw_trial."md_fg_packaging_materials") AS src, (SELECT count(*) FROM raw.trial__md_fg_packaging_materials) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_finished_goods' AS tbl, (SELECT count(*) FROM fdw_trial."md_finished_goods") AS src, (SELECT count(*) FROM raw.trial__md_finished_goods) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_ierp_items' AS tbl, (SELECT count(*) FROM fdw_trial."md_ierp_items") AS src, (SELECT count(*) FROM raw.trial__md_ierp_items) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_packaging_materials' AS tbl, (SELECT count(*) FROM fdw_trial."md_packaging_materials") AS src, (SELECT count(*) FROM raw.trial__md_packaging_materials) AS raw_rows
UNION ALL
SELECT 'raw.trial__notification_user_status' AS tbl, (SELECT count(*) FROM fdw_trial."notification_user_status") AS src, (SELECT count(*) FROM raw.trial__notification_user_status) AS raw_rows
UNION ALL
SELECT 'raw.trial__notifications' AS tbl, (SELECT count(*) FROM fdw_trial."notifications") AS src, (SELECT count(*) FROM raw.trial__notifications) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_files' AS tbl, (SELECT count(*) FROM fdw_trial."pm_files") AS src, (SELECT count(*) FROM raw.trial__pm_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_improvement_files' AS tbl, (SELECT count(*) FROM fdw_trial."pm_improvement_files") AS src, (SELECT count(*) FROM raw.trial__pm_improvement_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_improvements' AS tbl, (SELECT count(*) FROM fdw_trial."pm_improvements") AS src, (SELECT count(*) FROM raw.trial__pm_improvements) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_milestones' AS tbl, (SELECT count(*) FROM fdw_trial."pm_milestones") AS src, (SELECT count(*) FROM raw.trial__pm_milestones) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_projects' AS tbl, (SELECT count(*) FROM fdw_trial."pm_projects") AS src, (SELECT count(*) FROM raw.trial__pm_projects) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_purchase_order_items' AS tbl, (SELECT count(*) FROM fdw_trial."pm_purchase_order_items") AS src, (SELECT count(*) FROM raw.trial__pm_purchase_order_items) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_purchase_orders' AS tbl, (SELECT count(*) FROM fdw_trial."pm_purchase_orders") AS src, (SELECT count(*) FROM raw.trial__pm_purchase_orders) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_quotations' AS tbl, (SELECT count(*) FROM fdw_trial."pm_quotations") AS src, (SELECT count(*) FROM raw.trial__pm_quotations) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_settings' AS tbl, (SELECT count(*) FROM fdw_trial."pm_settings") AS src, (SELECT count(*) FROM raw.trial__pm_settings) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_stage_templates' AS tbl, (SELECT count(*) FROM fdw_trial."pm_stage_templates") AS src, (SELECT count(*) FROM raw.trial__pm_stage_templates) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_stages' AS tbl, (SELECT count(*) FROM fdw_trial."pm_stages") AS src, (SELECT count(*) FROM raw.trial__pm_stages) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_tooling_approvals' AS tbl, (SELECT count(*) FROM fdw_trial."pm_tooling_approvals") AS src, (SELECT count(*) FROM raw.trial__pm_tooling_approvals) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_tooling_items' AS tbl, (SELECT count(*) FROM fdw_trial."pm_tooling_items") AS src, (SELECT count(*) FROM raw.trial__pm_tooling_items) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_toolings' AS tbl, (SELECT count(*) FROM fdw_trial."pm_toolings") AS src, (SELECT count(*) FROM raw.trial__pm_toolings) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_vendor_contacts' AS tbl, (SELECT count(*) FROM fdw_trial."pm_vendor_contacts") AS src, (SELECT count(*) FROM raw.trial__pm_vendor_contacts) AS raw_rows
UNION ALL
SELECT 'raw.trial__products' AS tbl, (SELECT count(*) FROM fdw_trial."products") AS src, (SELECT count(*) FROM raw.trial__products) AS raw_rows
UNION ALL
SELECT 'raw.trial__trial_additional_attachments' AS tbl, (SELECT count(*) FROM fdw_trial."trial_additional_attachments") AS src, (SELECT count(*) FROM raw.trial__trial_additional_attachments) AS raw_rows
UNION ALL
SELECT 'raw.trial__trial_attachment_files' AS tbl, (SELECT count(*) FROM fdw_trial."trial_attachment_files") AS src, (SELECT count(*) FROM raw.trial__trial_attachment_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__trial_edit_permissions' AS tbl, (SELECT count(*) FROM fdw_trial."trial_edit_permissions") AS src, (SELECT count(*) FROM raw.trial__trial_edit_permissions) AS raw_rows
UNION ALL
SELECT 'raw.trial__trial_line_configuration_reports' AS tbl, (SELECT count(*) FROM fdw_trial."trial_line_configuration_reports") AS src, (SELECT count(*) FROM raw.trial__trial_line_configuration_reports) AS raw_rows
UNION ALL
SELECT 'raw.trial__trials_header' AS tbl, (SELECT count(*) FROM fdw_trial."trials_header") AS src, (SELECT count(*) FROM raw.trial__trials_header) AS raw_rows
UNION ALL
SELECT 'raw.trial__trials_results' AS tbl, (SELECT count(*) FROM fdw_trial."trials_results") AS src, (SELECT count(*) FROM raw.trial__trials_results) AS raw_rows
UNION ALL
SELECT 'raw.trial__trials_review' AS tbl, (SELECT count(*) FROM fdw_trial."trials_review") AS src, (SELECT count(*) FROM raw.trial__trials_review) AS raw_rows
UNION ALL
SELECT 'raw.trial__trials_weighing' AS tbl, (SELECT count(*) FROM fdw_trial."trials_weighing") AS src, (SELECT count(*) FROM raw.trial__trials_weighing) AS raw_rows
UNION ALL
SELECT 'raw.trial__validation_parameters' AS tbl, (SELECT count(*) FROM fdw_trial."validation_parameters") AS src, (SELECT count(*) FROM raw.trial__validation_parameters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_assessment_extras' AS tbl, (SELECT count(*) FROM fdw_trial."vd_assessment_extras") AS src, (SELECT count(*) FROM raw.trial__vd_assessment_extras) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_assessment_items' AS tbl, (SELECT count(*) FROM fdw_trial."vd_assessment_items") AS src, (SELECT count(*) FROM raw.trial__vd_assessment_items) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_assessments' AS tbl, (SELECT count(*) FROM fdw_trial."vd_assessments") AS src, (SELECT count(*) FROM raw.trial__vd_assessments) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_attempt_reasons' AS tbl, (SELECT count(*) FROM fdw_trial."vd_attempt_reasons") AS src, (SELECT count(*) FROM raw.trial__vd_attempt_reasons) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_case_classifications' AS tbl, (SELECT count(*) FROM fdw_trial."vd_case_classifications") AS src, (SELECT count(*) FROM raw.trial__vd_case_classifications) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_case_counters' AS tbl, (SELECT count(*) FROM fdw_trial."vd_case_counters") AS src, (SELECT count(*) FROM raw.trial__vd_case_counters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_case_links' AS tbl, (SELECT count(*) FROM fdw_trial."vd_case_links") AS src, (SELECT count(*) FROM raw.trial__vd_case_links) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_case_statuses' AS tbl, (SELECT count(*) FROM fdw_trial."vd_case_statuses") AS src, (SELECT count(*) FROM raw.trial__vd_case_statuses) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_cases' AS tbl, (SELECT count(*) FROM fdw_trial."vd_cases") AS src, (SELECT count(*) FROM raw.trial__vd_cases) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_feedback_loop_steps' AS tbl, (SELECT count(*) FROM fdw_trial."vd_feedback_loop_steps") AS src, (SELECT count(*) FROM raw.trial__vd_feedback_loop_steps) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_feedback_loops' AS tbl, (SELECT count(*) FROM fdw_trial."vd_feedback_loops") AS src, (SELECT count(*) FROM raw.trial__vd_feedback_loops) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_fg_mappings' AS tbl, (SELECT count(*) FROM fdw_trial."vd_fg_mappings") AS src, (SELECT count(*) FROM raw.trial__vd_fg_mappings) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_evidence' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_evidence") AS src, (SELECT count(*) FROM raw.trial__vd_im_evidence) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_files' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_files") AS src, (SELECT count(*) FROM raw.trial__vd_im_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_masters' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_masters") AS src, (SELECT count(*) FROM raw.trial__vd_im_masters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_numbers' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_numbers") AS src, (SELECT count(*) FROM raw.trial__vd_im_numbers) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_parameters' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_parameters") AS src, (SELECT count(*) FROM raw.trial__vd_im_parameters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_revisions' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_revisions") AS src, (SELECT count(*) FROM raw.trial__vd_im_revisions) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_signoffs' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_signoffs") AS src, (SELECT count(*) FROM raw.trial__vd_im_signoffs) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_improvement_evaluations' AS tbl, (SELECT count(*) FROM fdw_trial."vd_improvement_evaluations") AS src, (SELECT count(*) FROM raw.trial__vd_improvement_evaluations) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_improvement_numbers' AS tbl, (SELECT count(*) FROM fdw_trial."vd_improvement_numbers") AS src, (SELECT count(*) FROM raw.trial__vd_improvement_numbers) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_journey_comments' AS tbl, (SELECT count(*) FROM fdw_trial."vd_journey_comments") AS src, (SELECT count(*) FROM raw.trial__vd_journey_comments) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_journey_documents' AS tbl, (SELECT count(*) FROM fdw_trial."vd_journey_documents") AS src, (SELECT count(*) FROM raw.trial__vd_journey_documents) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_mixing_files' AS tbl, (SELECT count(*) FROM fdw_trial."vd_mixing_files") AS src, (SELECT count(*) FROM raw.trial__vd_mixing_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_mixing_results' AS tbl, (SELECT count(*) FROM fdw_trial."vd_mixing_results") AS src, (SELECT count(*) FROM raw.trial__vd_mixing_results) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_mixing_reviews' AS tbl, (SELECT count(*) FROM fdw_trial."vd_mixing_reviews") AS src, (SELECT count(*) FROM raw.trial__vd_mixing_reviews) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_mixings' AS tbl, (SELECT count(*) FROM fdw_trial."vd_mixings") AS src, (SELECT count(*) FROM raw.trial__vd_mixings) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_number_counters' AS tbl, (SELECT count(*) FROM fdw_trial."vd_number_counters") AS src, (SELECT count(*) FROM raw.trial__vd_number_counters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_qco_forms' AS tbl, (SELECT count(*) FROM fdw_trial."vd_qco_forms") AS src, (SELECT count(*) FROM raw.trial__vd_qco_forms) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_qco_numbers' AS tbl, (SELECT count(*) FROM fdw_trial."vd_qco_numbers") AS src, (SELECT count(*) FROM raw.trial__vd_qco_numbers) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_risk_assessment_changes' AS tbl, (SELECT count(*) FROM fdw_trial."vd_risk_assessment_changes") AS src, (SELECT count(*) FROM raw.trial__vd_risk_assessment_changes) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_risk_assessment_depts' AS tbl, (SELECT count(*) FROM fdw_trial."vd_risk_assessment_depts") AS src, (SELECT count(*) FROM raw.trial__vd_risk_assessment_depts) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_risk_assessments' AS tbl, (SELECT count(*) FROM fdw_trial."vd_risk_assessments") AS src, (SELECT count(*) FROM raw.trial__vd_risk_assessments) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_trial_client_decisions' AS tbl, (SELECT count(*) FROM fdw_trial."vd_trial_client_decisions") AS src, (SELECT count(*) FROM raw.trial__vd_trial_client_decisions) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_trial_delete_requests' AS tbl, (SELECT count(*) FROM fdw_trial."vd_trial_delete_requests") AS src, (SELECT count(*) FROM raw.trial__vd_trial_delete_requests) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_trial_meta' AS tbl, (SELECT count(*) FROM fdw_trial."vd_trial_meta") AS src, (SELECT count(*) FROM raw.trial__vd_trial_meta) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_trial_validation_dates' AS tbl, (SELECT count(*) FROM fdw_trial."vd_trial_validation_dates") AS src, (SELECT count(*) FROM raw.trial__vd_trial_validation_dates) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_validation_plans' AS tbl, (SELECT count(*) FROM fdw_trial."vd_validation_plans") AS src, (SELECT count(*) FROM raw.trial__vd_validation_plans) AS raw_rows
UNION ALL
SELECT 'raw.ipc__agent_conversation_messages' AS tbl, (SELECT count(*) FROM fdw_ipc."agent_conversation_messages") AS src, (SELECT count(*) FROM raw.ipc__agent_conversation_messages) AS raw_rows
UNION ALL
SELECT 'raw.ipc__agent_conversations' AS tbl, (SELECT count(*) FROM fdw_ipc."agent_conversations") AS src, (SELECT count(*) FROM raw.ipc__agent_conversations) AS raw_rows
UNION ALL
SELECT 'raw.ipc__fg_bulk_consumption' AS tbl, (SELECT count(*) FROM fdw_ipc."fg_bulk_consumption") AS src, (SELECT count(*) FROM raw.ipc__fg_bulk_consumption) AS raw_rows
UNION ALL
SELECT 'raw.ipc__filling_check_revision_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."filling_check_revision_samples") AS src, (SELECT count(*) FROM raw.ipc__filling_check_revision_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__filling_check_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."filling_check_revisions") AS src, (SELECT count(*) FROM raw.ipc__filling_check_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__filling_check_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."filling_check_samples") AS src, (SELECT count(*) FROM raw.ipc__filling_check_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__filling_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."filling_checks") AS src, (SELECT count(*) FROM raw.ipc__filling_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__finished_check_revision_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."finished_check_revision_samples") AS src, (SELECT count(*) FROM raw.ipc__finished_check_revision_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__finished_check_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."finished_check_revisions") AS src, (SELECT count(*) FROM raw.ipc__finished_check_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__finished_check_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."finished_check_samples") AS src, (SELECT count(*) FROM raw.ipc__finished_check_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__finished_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."finished_checks") AS src, (SELECT count(*) FROM raw.ipc__finished_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_ai_field_feedback' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_ai_field_feedback") AS src, (SELECT count(*) FROM raw.ipc__ipc_ai_field_feedback) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_approval_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_approval_revisions") AS src, (SELECT count(*) FROM raw.ipc__ipc_approval_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_approvals' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_approvals") AS src, (SELECT count(*) FROM raw.ipc__ipc_approvals) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_approved_batches_completed' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_approved_batches_completed") AS src, (SELECT count(*) FROM raw.ipc__ipc_approved_batches_completed) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_attachments' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_attachments") AS src, (SELECT count(*) FROM raw.ipc__ipc_attachments) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batch_bulk_codes' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batch_bulk_codes") AS src, (SELECT count(*) FROM raw.ipc__ipc_batch_bulk_codes) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batch_im_events' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batch_im_events") AS src, (SELECT count(*) FROM raw.ipc__ipc_batch_im_events) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batch_im_outcomes' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batch_im_outcomes") AS src, (SELECT count(*) FROM raw.ipc__ipc_batch_im_outcomes) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batch_im_snapshots' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batch_im_snapshots") AS src, (SELECT count(*) FROM raw.ipc__ipc_batch_im_snapshots) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batches' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batches") AS src, (SELECT count(*) FROM raw.ipc__ipc_batches) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_client_events' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_client_events") AS src, (SELECT count(*) FROM raw.ipc__ipc_client_events) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_data_flags' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_data_flags") AS src, (SELECT count(*) FROM raw.ipc__ipc_data_flags) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_fg_batches' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_fg_batches") AS src, (SELECT count(*) FROM raw.ipc__ipc_fg_batches) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_logs' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_logs") AS src, (SELECT count(*) FROM raw.ipc__ipc_logs) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_no_batch_normalized' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_no_batch_normalized") AS src, (SELECT count(*) FROM raw.ipc__ipc_no_batch_normalized) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_print_logs' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_print_logs") AS src, (SELECT count(*) FROM raw.ipc__ipc_print_logs) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_print_stage_migrated' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_print_stage_migrated") AS src, (SELECT count(*) FROM raw.ipc__ipc_print_stage_migrated) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_report_documents' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_report_documents") AS src, (SELECT count(*) FROM raw.ipc__ipc_report_documents) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_round_corrections' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_round_corrections") AS src, (SELECT count(*) FROM raw.ipc__ipc_round_corrections) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_settings' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_settings") AS src, (SELECT count(*) FROM raw.ipc__ipc_settings) AS raw_rows
UNION ALL
SELECT 'raw.ipc__master_lines' AS tbl, (SELECT count(*) FROM fdw_ipc."master_lines") AS src, (SELECT count(*) FROM raw.ipc__master_lines) AS raw_rows
UNION ALL
SELECT 'raw.ipc__master_product_bulk_codes' AS tbl, (SELECT count(*) FROM fdw_ipc."master_product_bulk_codes") AS src, (SELECT count(*) FROM raw.ipc__master_product_bulk_codes) AS raw_rows
UNION ALL
SELECT 'raw.ipc__master_products' AS tbl, (SELECT count(*) FROM fdw_ipc."master_products") AS src, (SELECT count(*) FROM raw.ipc__master_products) AS raw_rows
UNION ALL
SELECT 'raw.ipc__master_test_types' AS tbl, (SELECT count(*) FROM fdw_ipc."master_test_types") AS src, (SELECT count(*) FROM raw.ipc__master_test_types) AS raw_rows
UNION ALL
SELECT 'raw.ipc__micro_check_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."micro_check_revisions") AS src, (SELECT count(*) FROM raw.ipc__micro_check_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__micro_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."micro_checks") AS src, (SELECT count(*) FROM raw.ipc__micro_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__packing_check_revision_photos' AS tbl, (SELECT count(*) FROM fdw_ipc."packing_check_revision_photos") AS src, (SELECT count(*) FROM raw.ipc__packing_check_revision_photos) AS raw_rows
UNION ALL
SELECT 'raw.ipc__packing_check_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."packing_check_revisions") AS src, (SELECT count(*) FROM raw.ipc__packing_check_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__packing_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."packing_checks") AS src, (SELECT count(*) FROM raw.ipc__packing_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__roles' AS tbl, (SELECT count(*) FROM fdw_ipc."roles") AS src, (SELECT count(*) FROM raw.ipc__roles) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_checks") AS src, (SELECT count(*) FROM raw.ipc__startup_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_inspection_items' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_inspection_items") AS src, (SELECT count(*) FROM raw.ipc__startup_inspection_items) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_inspection_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_inspection_samples") AS src, (SELECT count(*) FROM raw.ipc__startup_inspection_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_inspection_test_results' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_inspection_test_results") AS src, (SELECT count(*) FROM raw.ipc__startup_inspection_test_results) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_inspections' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_inspections") AS src, (SELECT count(*) FROM raw.ipc__startup_inspections) AS raw_rows
) v;

-- 2) Only the mismatches (expect zero rows).
SELECT * FROM (
SELECT 'raw.trial__activity_logs' AS tbl, (SELECT count(*) FROM fdw_trial."activity_logs") AS src, (SELECT count(*) FROM raw.trial__activity_logs) AS raw_rows
UNION ALL
SELECT 'raw.trial__audit_logs' AS tbl, (SELECT count(*) FROM fdw_trial."audit_logs") AS src, (SELECT count(*) FROM raw.trial__audit_logs) AS raw_rows
UNION ALL
SELECT 'raw.trial__line_configuration_lane_users' AS tbl, (SELECT count(*) FROM fdw_trial."line_configuration_lane_users") AS src, (SELECT count(*) FROM raw.trial__line_configuration_lane_users) AS raw_rows
UNION ALL
SELECT 'raw.trial__line_configuration_lanes' AS tbl, (SELECT count(*) FROM fdw_trial."line_configuration_lanes") AS src, (SELECT count(*) FROM raw.trial__line_configuration_lanes) AS raw_rows
UNION ALL
SELECT 'raw.trial__master_options' AS tbl, (SELECT count(*) FROM fdw_trial."master_options") AS src, (SELECT count(*) FROM raw.trial__master_options) AS raw_rows
UNION ALL
SELECT 'raw.trial__mc_equipment' AS tbl, (SELECT count(*) FROM fdw_trial."mc_equipment") AS src, (SELECT count(*) FROM raw.trial__mc_equipment) AS raw_rows
UNION ALL
SELECT 'raw.trial__mc_lines' AS tbl, (SELECT count(*) FROM fdw_trial."mc_lines") AS src, (SELECT count(*) FROM raw.trial__mc_lines) AS raw_rows
UNION ALL
SELECT 'raw.trial__mc_option_maps' AS tbl, (SELECT count(*) FROM fdw_trial."mc_option_maps") AS src, (SELECT count(*) FROM raw.trial__mc_option_maps) AS raw_rows
UNION ALL
SELECT 'raw.trial__mc_plants' AS tbl, (SELECT count(*) FROM fdw_trial."mc_plants") AS src, (SELECT count(*) FROM raw.trial__mc_plants) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_brands' AS tbl, (SELECT count(*) FROM fdw_trial."md_brands") AS src, (SELECT count(*) FROM raw.trial__md_brands) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_bulks' AS tbl, (SELECT count(*) FROM fdw_trial."md_bulks") AS src, (SELECT count(*) FROM raw.trial__md_bulks) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_change_logs' AS tbl, (SELECT count(*) FROM fdw_trial."md_change_logs") AS src, (SELECT count(*) FROM raw.trial__md_change_logs) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_customers' AS tbl, (SELECT count(*) FROM fdw_trial."md_customers") AS src, (SELECT count(*) FROM raw.trial__md_customers) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_fg_bulks' AS tbl, (SELECT count(*) FROM fdw_trial."md_fg_bulks") AS src, (SELECT count(*) FROM raw.trial__md_fg_bulks) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_fg_packaging_materials' AS tbl, (SELECT count(*) FROM fdw_trial."md_fg_packaging_materials") AS src, (SELECT count(*) FROM raw.trial__md_fg_packaging_materials) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_finished_goods' AS tbl, (SELECT count(*) FROM fdw_trial."md_finished_goods") AS src, (SELECT count(*) FROM raw.trial__md_finished_goods) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_ierp_items' AS tbl, (SELECT count(*) FROM fdw_trial."md_ierp_items") AS src, (SELECT count(*) FROM raw.trial__md_ierp_items) AS raw_rows
UNION ALL
SELECT 'raw.trial__md_packaging_materials' AS tbl, (SELECT count(*) FROM fdw_trial."md_packaging_materials") AS src, (SELECT count(*) FROM raw.trial__md_packaging_materials) AS raw_rows
UNION ALL
SELECT 'raw.trial__notification_user_status' AS tbl, (SELECT count(*) FROM fdw_trial."notification_user_status") AS src, (SELECT count(*) FROM raw.trial__notification_user_status) AS raw_rows
UNION ALL
SELECT 'raw.trial__notifications' AS tbl, (SELECT count(*) FROM fdw_trial."notifications") AS src, (SELECT count(*) FROM raw.trial__notifications) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_files' AS tbl, (SELECT count(*) FROM fdw_trial."pm_files") AS src, (SELECT count(*) FROM raw.trial__pm_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_improvement_files' AS tbl, (SELECT count(*) FROM fdw_trial."pm_improvement_files") AS src, (SELECT count(*) FROM raw.trial__pm_improvement_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_improvements' AS tbl, (SELECT count(*) FROM fdw_trial."pm_improvements") AS src, (SELECT count(*) FROM raw.trial__pm_improvements) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_milestones' AS tbl, (SELECT count(*) FROM fdw_trial."pm_milestones") AS src, (SELECT count(*) FROM raw.trial__pm_milestones) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_projects' AS tbl, (SELECT count(*) FROM fdw_trial."pm_projects") AS src, (SELECT count(*) FROM raw.trial__pm_projects) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_purchase_order_items' AS tbl, (SELECT count(*) FROM fdw_trial."pm_purchase_order_items") AS src, (SELECT count(*) FROM raw.trial__pm_purchase_order_items) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_purchase_orders' AS tbl, (SELECT count(*) FROM fdw_trial."pm_purchase_orders") AS src, (SELECT count(*) FROM raw.trial__pm_purchase_orders) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_quotations' AS tbl, (SELECT count(*) FROM fdw_trial."pm_quotations") AS src, (SELECT count(*) FROM raw.trial__pm_quotations) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_settings' AS tbl, (SELECT count(*) FROM fdw_trial."pm_settings") AS src, (SELECT count(*) FROM raw.trial__pm_settings) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_stage_templates' AS tbl, (SELECT count(*) FROM fdw_trial."pm_stage_templates") AS src, (SELECT count(*) FROM raw.trial__pm_stage_templates) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_stages' AS tbl, (SELECT count(*) FROM fdw_trial."pm_stages") AS src, (SELECT count(*) FROM raw.trial__pm_stages) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_tooling_approvals' AS tbl, (SELECT count(*) FROM fdw_trial."pm_tooling_approvals") AS src, (SELECT count(*) FROM raw.trial__pm_tooling_approvals) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_tooling_items' AS tbl, (SELECT count(*) FROM fdw_trial."pm_tooling_items") AS src, (SELECT count(*) FROM raw.trial__pm_tooling_items) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_toolings' AS tbl, (SELECT count(*) FROM fdw_trial."pm_toolings") AS src, (SELECT count(*) FROM raw.trial__pm_toolings) AS raw_rows
UNION ALL
SELECT 'raw.trial__pm_vendor_contacts' AS tbl, (SELECT count(*) FROM fdw_trial."pm_vendor_contacts") AS src, (SELECT count(*) FROM raw.trial__pm_vendor_contacts) AS raw_rows
UNION ALL
SELECT 'raw.trial__products' AS tbl, (SELECT count(*) FROM fdw_trial."products") AS src, (SELECT count(*) FROM raw.trial__products) AS raw_rows
UNION ALL
SELECT 'raw.trial__trial_additional_attachments' AS tbl, (SELECT count(*) FROM fdw_trial."trial_additional_attachments") AS src, (SELECT count(*) FROM raw.trial__trial_additional_attachments) AS raw_rows
UNION ALL
SELECT 'raw.trial__trial_attachment_files' AS tbl, (SELECT count(*) FROM fdw_trial."trial_attachment_files") AS src, (SELECT count(*) FROM raw.trial__trial_attachment_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__trial_edit_permissions' AS tbl, (SELECT count(*) FROM fdw_trial."trial_edit_permissions") AS src, (SELECT count(*) FROM raw.trial__trial_edit_permissions) AS raw_rows
UNION ALL
SELECT 'raw.trial__trial_line_configuration_reports' AS tbl, (SELECT count(*) FROM fdw_trial."trial_line_configuration_reports") AS src, (SELECT count(*) FROM raw.trial__trial_line_configuration_reports) AS raw_rows
UNION ALL
SELECT 'raw.trial__trials_header' AS tbl, (SELECT count(*) FROM fdw_trial."trials_header") AS src, (SELECT count(*) FROM raw.trial__trials_header) AS raw_rows
UNION ALL
SELECT 'raw.trial__trials_results' AS tbl, (SELECT count(*) FROM fdw_trial."trials_results") AS src, (SELECT count(*) FROM raw.trial__trials_results) AS raw_rows
UNION ALL
SELECT 'raw.trial__trials_review' AS tbl, (SELECT count(*) FROM fdw_trial."trials_review") AS src, (SELECT count(*) FROM raw.trial__trials_review) AS raw_rows
UNION ALL
SELECT 'raw.trial__trials_weighing' AS tbl, (SELECT count(*) FROM fdw_trial."trials_weighing") AS src, (SELECT count(*) FROM raw.trial__trials_weighing) AS raw_rows
UNION ALL
SELECT 'raw.trial__validation_parameters' AS tbl, (SELECT count(*) FROM fdw_trial."validation_parameters") AS src, (SELECT count(*) FROM raw.trial__validation_parameters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_assessment_extras' AS tbl, (SELECT count(*) FROM fdw_trial."vd_assessment_extras") AS src, (SELECT count(*) FROM raw.trial__vd_assessment_extras) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_assessment_items' AS tbl, (SELECT count(*) FROM fdw_trial."vd_assessment_items") AS src, (SELECT count(*) FROM raw.trial__vd_assessment_items) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_assessments' AS tbl, (SELECT count(*) FROM fdw_trial."vd_assessments") AS src, (SELECT count(*) FROM raw.trial__vd_assessments) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_attempt_reasons' AS tbl, (SELECT count(*) FROM fdw_trial."vd_attempt_reasons") AS src, (SELECT count(*) FROM raw.trial__vd_attempt_reasons) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_case_classifications' AS tbl, (SELECT count(*) FROM fdw_trial."vd_case_classifications") AS src, (SELECT count(*) FROM raw.trial__vd_case_classifications) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_case_counters' AS tbl, (SELECT count(*) FROM fdw_trial."vd_case_counters") AS src, (SELECT count(*) FROM raw.trial__vd_case_counters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_case_links' AS tbl, (SELECT count(*) FROM fdw_trial."vd_case_links") AS src, (SELECT count(*) FROM raw.trial__vd_case_links) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_case_statuses' AS tbl, (SELECT count(*) FROM fdw_trial."vd_case_statuses") AS src, (SELECT count(*) FROM raw.trial__vd_case_statuses) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_cases' AS tbl, (SELECT count(*) FROM fdw_trial."vd_cases") AS src, (SELECT count(*) FROM raw.trial__vd_cases) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_feedback_loop_steps' AS tbl, (SELECT count(*) FROM fdw_trial."vd_feedback_loop_steps") AS src, (SELECT count(*) FROM raw.trial__vd_feedback_loop_steps) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_feedback_loops' AS tbl, (SELECT count(*) FROM fdw_trial."vd_feedback_loops") AS src, (SELECT count(*) FROM raw.trial__vd_feedback_loops) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_fg_mappings' AS tbl, (SELECT count(*) FROM fdw_trial."vd_fg_mappings") AS src, (SELECT count(*) FROM raw.trial__vd_fg_mappings) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_evidence' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_evidence") AS src, (SELECT count(*) FROM raw.trial__vd_im_evidence) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_files' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_files") AS src, (SELECT count(*) FROM raw.trial__vd_im_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_masters' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_masters") AS src, (SELECT count(*) FROM raw.trial__vd_im_masters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_numbers' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_numbers") AS src, (SELECT count(*) FROM raw.trial__vd_im_numbers) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_parameters' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_parameters") AS src, (SELECT count(*) FROM raw.trial__vd_im_parameters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_revisions' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_revisions") AS src, (SELECT count(*) FROM raw.trial__vd_im_revisions) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_im_signoffs' AS tbl, (SELECT count(*) FROM fdw_trial."vd_im_signoffs") AS src, (SELECT count(*) FROM raw.trial__vd_im_signoffs) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_improvement_evaluations' AS tbl, (SELECT count(*) FROM fdw_trial."vd_improvement_evaluations") AS src, (SELECT count(*) FROM raw.trial__vd_improvement_evaluations) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_improvement_numbers' AS tbl, (SELECT count(*) FROM fdw_trial."vd_improvement_numbers") AS src, (SELECT count(*) FROM raw.trial__vd_improvement_numbers) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_journey_comments' AS tbl, (SELECT count(*) FROM fdw_trial."vd_journey_comments") AS src, (SELECT count(*) FROM raw.trial__vd_journey_comments) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_journey_documents' AS tbl, (SELECT count(*) FROM fdw_trial."vd_journey_documents") AS src, (SELECT count(*) FROM raw.trial__vd_journey_documents) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_mixing_files' AS tbl, (SELECT count(*) FROM fdw_trial."vd_mixing_files") AS src, (SELECT count(*) FROM raw.trial__vd_mixing_files) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_mixing_results' AS tbl, (SELECT count(*) FROM fdw_trial."vd_mixing_results") AS src, (SELECT count(*) FROM raw.trial__vd_mixing_results) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_mixing_reviews' AS tbl, (SELECT count(*) FROM fdw_trial."vd_mixing_reviews") AS src, (SELECT count(*) FROM raw.trial__vd_mixing_reviews) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_mixings' AS tbl, (SELECT count(*) FROM fdw_trial."vd_mixings") AS src, (SELECT count(*) FROM raw.trial__vd_mixings) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_number_counters' AS tbl, (SELECT count(*) FROM fdw_trial."vd_number_counters") AS src, (SELECT count(*) FROM raw.trial__vd_number_counters) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_qco_forms' AS tbl, (SELECT count(*) FROM fdw_trial."vd_qco_forms") AS src, (SELECT count(*) FROM raw.trial__vd_qco_forms) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_qco_numbers' AS tbl, (SELECT count(*) FROM fdw_trial."vd_qco_numbers") AS src, (SELECT count(*) FROM raw.trial__vd_qco_numbers) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_risk_assessment_changes' AS tbl, (SELECT count(*) FROM fdw_trial."vd_risk_assessment_changes") AS src, (SELECT count(*) FROM raw.trial__vd_risk_assessment_changes) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_risk_assessment_depts' AS tbl, (SELECT count(*) FROM fdw_trial."vd_risk_assessment_depts") AS src, (SELECT count(*) FROM raw.trial__vd_risk_assessment_depts) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_risk_assessments' AS tbl, (SELECT count(*) FROM fdw_trial."vd_risk_assessments") AS src, (SELECT count(*) FROM raw.trial__vd_risk_assessments) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_trial_client_decisions' AS tbl, (SELECT count(*) FROM fdw_trial."vd_trial_client_decisions") AS src, (SELECT count(*) FROM raw.trial__vd_trial_client_decisions) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_trial_delete_requests' AS tbl, (SELECT count(*) FROM fdw_trial."vd_trial_delete_requests") AS src, (SELECT count(*) FROM raw.trial__vd_trial_delete_requests) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_trial_meta' AS tbl, (SELECT count(*) FROM fdw_trial."vd_trial_meta") AS src, (SELECT count(*) FROM raw.trial__vd_trial_meta) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_trial_validation_dates' AS tbl, (SELECT count(*) FROM fdw_trial."vd_trial_validation_dates") AS src, (SELECT count(*) FROM raw.trial__vd_trial_validation_dates) AS raw_rows
UNION ALL
SELECT 'raw.trial__vd_validation_plans' AS tbl, (SELECT count(*) FROM fdw_trial."vd_validation_plans") AS src, (SELECT count(*) FROM raw.trial__vd_validation_plans) AS raw_rows
UNION ALL
SELECT 'raw.ipc__agent_conversation_messages' AS tbl, (SELECT count(*) FROM fdw_ipc."agent_conversation_messages") AS src, (SELECT count(*) FROM raw.ipc__agent_conversation_messages) AS raw_rows
UNION ALL
SELECT 'raw.ipc__agent_conversations' AS tbl, (SELECT count(*) FROM fdw_ipc."agent_conversations") AS src, (SELECT count(*) FROM raw.ipc__agent_conversations) AS raw_rows
UNION ALL
SELECT 'raw.ipc__fg_bulk_consumption' AS tbl, (SELECT count(*) FROM fdw_ipc."fg_bulk_consumption") AS src, (SELECT count(*) FROM raw.ipc__fg_bulk_consumption) AS raw_rows
UNION ALL
SELECT 'raw.ipc__filling_check_revision_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."filling_check_revision_samples") AS src, (SELECT count(*) FROM raw.ipc__filling_check_revision_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__filling_check_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."filling_check_revisions") AS src, (SELECT count(*) FROM raw.ipc__filling_check_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__filling_check_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."filling_check_samples") AS src, (SELECT count(*) FROM raw.ipc__filling_check_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__filling_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."filling_checks") AS src, (SELECT count(*) FROM raw.ipc__filling_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__finished_check_revision_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."finished_check_revision_samples") AS src, (SELECT count(*) FROM raw.ipc__finished_check_revision_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__finished_check_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."finished_check_revisions") AS src, (SELECT count(*) FROM raw.ipc__finished_check_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__finished_check_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."finished_check_samples") AS src, (SELECT count(*) FROM raw.ipc__finished_check_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__finished_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."finished_checks") AS src, (SELECT count(*) FROM raw.ipc__finished_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_ai_field_feedback' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_ai_field_feedback") AS src, (SELECT count(*) FROM raw.ipc__ipc_ai_field_feedback) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_approval_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_approval_revisions") AS src, (SELECT count(*) FROM raw.ipc__ipc_approval_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_approvals' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_approvals") AS src, (SELECT count(*) FROM raw.ipc__ipc_approvals) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_approved_batches_completed' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_approved_batches_completed") AS src, (SELECT count(*) FROM raw.ipc__ipc_approved_batches_completed) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_attachments' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_attachments") AS src, (SELECT count(*) FROM raw.ipc__ipc_attachments) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batch_bulk_codes' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batch_bulk_codes") AS src, (SELECT count(*) FROM raw.ipc__ipc_batch_bulk_codes) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batch_im_events' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batch_im_events") AS src, (SELECT count(*) FROM raw.ipc__ipc_batch_im_events) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batch_im_outcomes' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batch_im_outcomes") AS src, (SELECT count(*) FROM raw.ipc__ipc_batch_im_outcomes) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batch_im_snapshots' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batch_im_snapshots") AS src, (SELECT count(*) FROM raw.ipc__ipc_batch_im_snapshots) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_batches' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_batches") AS src, (SELECT count(*) FROM raw.ipc__ipc_batches) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_client_events' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_client_events") AS src, (SELECT count(*) FROM raw.ipc__ipc_client_events) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_data_flags' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_data_flags") AS src, (SELECT count(*) FROM raw.ipc__ipc_data_flags) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_fg_batches' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_fg_batches") AS src, (SELECT count(*) FROM raw.ipc__ipc_fg_batches) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_logs' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_logs") AS src, (SELECT count(*) FROM raw.ipc__ipc_logs) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_no_batch_normalized' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_no_batch_normalized") AS src, (SELECT count(*) FROM raw.ipc__ipc_no_batch_normalized) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_print_logs' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_print_logs") AS src, (SELECT count(*) FROM raw.ipc__ipc_print_logs) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_print_stage_migrated' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_print_stage_migrated") AS src, (SELECT count(*) FROM raw.ipc__ipc_print_stage_migrated) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_report_documents' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_report_documents") AS src, (SELECT count(*) FROM raw.ipc__ipc_report_documents) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_round_corrections' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_round_corrections") AS src, (SELECT count(*) FROM raw.ipc__ipc_round_corrections) AS raw_rows
UNION ALL
SELECT 'raw.ipc__ipc_settings' AS tbl, (SELECT count(*) FROM fdw_ipc."ipc_settings") AS src, (SELECT count(*) FROM raw.ipc__ipc_settings) AS raw_rows
UNION ALL
SELECT 'raw.ipc__master_lines' AS tbl, (SELECT count(*) FROM fdw_ipc."master_lines") AS src, (SELECT count(*) FROM raw.ipc__master_lines) AS raw_rows
UNION ALL
SELECT 'raw.ipc__master_product_bulk_codes' AS tbl, (SELECT count(*) FROM fdw_ipc."master_product_bulk_codes") AS src, (SELECT count(*) FROM raw.ipc__master_product_bulk_codes) AS raw_rows
UNION ALL
SELECT 'raw.ipc__master_products' AS tbl, (SELECT count(*) FROM fdw_ipc."master_products") AS src, (SELECT count(*) FROM raw.ipc__master_products) AS raw_rows
UNION ALL
SELECT 'raw.ipc__master_test_types' AS tbl, (SELECT count(*) FROM fdw_ipc."master_test_types") AS src, (SELECT count(*) FROM raw.ipc__master_test_types) AS raw_rows
UNION ALL
SELECT 'raw.ipc__micro_check_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."micro_check_revisions") AS src, (SELECT count(*) FROM raw.ipc__micro_check_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__micro_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."micro_checks") AS src, (SELECT count(*) FROM raw.ipc__micro_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__packing_check_revision_photos' AS tbl, (SELECT count(*) FROM fdw_ipc."packing_check_revision_photos") AS src, (SELECT count(*) FROM raw.ipc__packing_check_revision_photos) AS raw_rows
UNION ALL
SELECT 'raw.ipc__packing_check_revisions' AS tbl, (SELECT count(*) FROM fdw_ipc."packing_check_revisions") AS src, (SELECT count(*) FROM raw.ipc__packing_check_revisions) AS raw_rows
UNION ALL
SELECT 'raw.ipc__packing_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."packing_checks") AS src, (SELECT count(*) FROM raw.ipc__packing_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__roles' AS tbl, (SELECT count(*) FROM fdw_ipc."roles") AS src, (SELECT count(*) FROM raw.ipc__roles) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_checks' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_checks") AS src, (SELECT count(*) FROM raw.ipc__startup_checks) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_inspection_items' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_inspection_items") AS src, (SELECT count(*) FROM raw.ipc__startup_inspection_items) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_inspection_samples' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_inspection_samples") AS src, (SELECT count(*) FROM raw.ipc__startup_inspection_samples) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_inspection_test_results' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_inspection_test_results") AS src, (SELECT count(*) FROM raw.ipc__startup_inspection_test_results) AS raw_rows
UNION ALL
SELECT 'raw.ipc__startup_inspections' AS tbl, (SELECT count(*) FROM fdw_ipc."startup_inspections") AS src, (SELECT count(*) FROM raw.ipc__startup_inspections) AS raw_rows
) v
WHERE src <> raw_rows
ORDER BY tbl;

<?php
// NULL identifies a configurable report. Existing links keep their original behavior.
return static function (PDO $db): void {
    if ($db->query("SHOW TABLES LIKE 'report_templates'")->fetchColumn()
        && !$db->query("SHOW COLUMNS FROM report_templates LIKE 'reviewed_work'")->fetchColumn()) {
        $db->exec('ALTER TABLE report_templates ADD COLUMN reviewed_work LONGTEXT NULL');
    }
};

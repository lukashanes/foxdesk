<?php

return static function (PDO $db): void {
    $table_query = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'debug_log'"
        : "SHOW TABLES LIKE 'debug_log'";
    if (!$db->query($table_query)->fetchColumn()) {
        return;
    }

    // Existing request contexts can contain arbitrary secrets. Bound the purge
    // to the rows present when it began and commit each batch independently.
    $last_id = (int) $db->query("SELECT MAX(id) FROM debug_log WHERE channel = 'request'")->fetchColumn();
    $select = $db->prepare("SELECT id FROM debug_log WHERE channel = 'request' AND id > ? AND id <= ? ORDER BY id LIMIT 500");
    $delete = $db->prepare("DELETE FROM debug_log WHERE channel = 'request' AND id > ? AND id <= ?");
    $cursor = 0;
    while ($cursor < $last_id) {
        $select->execute([$cursor, $last_id]);
        $ids = $select->fetchAll(PDO::FETCH_COLUMN);
        $select->closeCursor();
        if (!$ids) {
            break;
        }
        $end = (int) end($ids);
        $delete->execute([$cursor, $end]);
        $cursor = $end;
    }
};

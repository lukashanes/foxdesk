<?php

return static function (PDO $db): void {
    if (!$db->query("SHOW COLUMNS FROM attachments LIKE 'is_internal'")->fetchColumn()) {
        $db->exec('ALTER TABLE attachments ADD COLUMN is_internal TINYINT(1) NOT NULL DEFAULT 0 AFTER comment_id');
    }
    if (!$db->query("SHOW COLUMNS FROM attachments LIKE 'is_comment_attachment'")->fetchColumn()) {
        $db->exec('ALTER TABLE attachments ADD COLUMN is_comment_attachment TINYINT(1) NOT NULL DEFAULT 0 AFTER comment_id');
    }
    $db->exec('UPDATE attachments a JOIN comments c ON c.id = a.comment_id SET a.is_internal = 1 WHERE c.is_internal = 1 AND a.is_internal = 0');
    $db->exec('UPDATE attachments SET is_comment_attachment = 1 WHERE comment_id IS NOT NULL AND is_comment_attachment = 0');

    // Images pasted into an internal note used to be stored as ticket files.
    // Keep them internal unless the description or a public comment shows them too.
    $db->exec("UPDATE attachments a
        JOIN comments n ON n.ticket_id = a.ticket_id AND n.is_internal = 1 AND LOCATE(a.filename, n.content) > 0
        JOIN tickets t ON t.id = a.ticket_id AND LOCATE(a.filename, COALESCE(t.description, '')) = 0
        LEFT JOIN comments p ON p.ticket_id = a.ticket_id AND COALESCE(p.is_internal, 0) = 0 AND LOCATE(a.filename, p.content) > 0
        SET a.is_internal = 1
        WHERE a.comment_id IS NULL AND a.is_internal = 0 AND a.filename <> '' AND a.mime_type LIKE 'image/%' AND p.id IS NULL");

    if ($db->query("SHOW TABLES LIKE 'pending_deletions'")->fetchColumn()) {
        $deletions = $db->query("SELECT ticket_id, payload_json FROM pending_deletions WHERE resource_type = 'comment'");
        $update = $db->prepare('UPDATE attachments SET is_comment_attachment = 1, is_internal = GREATEST(is_internal, ?)
            WHERE id = ? AND ticket_id = ? AND comment_id IS NULL');
        foreach ($deletions->fetchAll(PDO::FETCH_ASSOC) as $deletion) {
            $payload = json_decode($deletion['payload_json'], true);
            foreach ((array) ($payload['attachment_ids'] ?? []) as $attachment_id) {
                $update->execute([(int) !empty($payload['comment']['is_internal']), (int) $attachment_id, (int) $deletion['ticket_id']]);
            }
        }
    }
};

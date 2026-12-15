<?php

// This reservation and the work rows must share the same transaction. The
// signature includes the workspace, author and a fresh nonce per approval.
function foxdesk_claim_work_plan(PDO $db, string $hash, array $plan): ?array
{
    $identity = [$hash, (int) $plan['tenant_id'], (int) $plan['user_id']];
    $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $insert = $db->prepare('INSERT INTO agent_plan_receipts
        (plan_hash, tenant_id, user_id, expires_at) VALUES (?, ?, ?, ?)');
    try {
        $insert->execute([...$identity, gmdate('Y-m-d H:i:s', strtotime($plan['expires_at']))]);
        return null;
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) !== ($mysql ? 1062 : 19)) {
            throw $e;
        }
    }

    // Use a current read under repeatable-read. Duplicate inserts already hold
    // shared locks. Upgrading them to exclusive locks here can deadlock readers.
    $select = $db->prepare('SELECT response_json FROM agent_plan_receipts
        WHERE plan_hash = ? AND tenant_id = ? AND user_id = ?' . ($mysql ? ' LOCK IN SHARE MODE' : ''));
    $select->execute($identity);
    $response = $select->fetchColumn();
    if (!is_string($response)) {
        throw new RuntimeException('Work-log receipt is incomplete.');
    }
    return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
}

function foxdesk_complete_work_plan(PDO $db, string $hash, array $plan, array $response): void
{
    $save = $db->prepare('UPDATE agent_plan_receipts SET response_json = ?
        WHERE plan_hash = ? AND tenant_id = ? AND user_id = ? AND response_json IS NULL');
    $save->execute([json_encode($response, JSON_THROW_ON_ERROR), $hash, $plan['tenant_id'], $plan['user_id']]);
    if ($save->rowCount() !== 1) {
        throw new RuntimeException('Work-log receipt was not saved.');
    }
    // A signed plan can only be used before its own expiry.
    $cleanup = $db->prepare('DELETE FROM agent_plan_receipts
        WHERE tenant_id = ? AND user_id = ? AND expires_at < ?');
    $cleanup->execute([$plan['tenant_id'], $plan['user_id'], gmdate('Y-m-d H:i:s', time() - 86400)]);
}

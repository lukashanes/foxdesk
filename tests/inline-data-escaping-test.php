<?php
/**
 * Data printed into a script block or into an event attribute must not be able
 * to leave it. A ticket title comes from an e-mail subject, a person's name
 * from their own profile, so both are written by people outside the team.
 */
$root = dirname(__DIR__);
$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $message . "\n";
    $failures += $ok ? 0 : 1;
};
$flags_of = static function (string $expression): int {
    $flags = 0;
    foreach (preg_split('/\s*\|\s*/', trim($expression)) as $name) {
        $flags |= defined($name) ? (int) constant($name) : 0;
    }
    return $flags;
};
$hostile = [
    'title' => '</script><script>alert(1)</script>',
    'name' => '&quot;);alert(2);//',
    'note' => "' onmouseover='alert(3)",
];

// The ticket page hands its settings, the title among them, to a script block.
$page = (string) file_get_contents($root . '/pages/ticket-detail.php');
$found = preg_match('/FoxDeskTicketDetailConfig = <\?php echo json_encode\(\$ticket_detail_js_config, ([A-Z_| ]+)\); \?>/', $page, $match);
$check($found === 1, 'ticket page prints its settings with explicit flags');
$printed = $found === 1 ? (string) json_encode($hostile, $flags_of($match[1])) : '<';
$check(!str_contains($printed, '<') && !str_contains($printed, '>') && !str_contains($printed, '&'),
    'ticket title cannot close the script block');
$check(json_decode($printed, true) === $hostile, 'the browser still reads the same values');

// Buttons that carry a whole record in an event attribute.
$files = [];
$scan = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/pages', FilesystemIterator::SKIP_DOTS));
foreach ($scan as $file) {
    $files[] = $file->getPathname();
}
$scan = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes', FilesystemIterator::SKIP_DOTS));
foreach ($scan as $file) {
    $files[] = $file->getPathname();
}
$attributes = 0;
$unsafe = [];
foreach ($files as $path) {
    if (!str_ends_with($path, '.php')) {
        continue;
    }
    $source = (string) file_get_contents($path);
    if (!preg_match_all('/on[a-z]+=\'[^\'<]*<\?php echo json_encode\(([^;]*?)\); \?>[^\']*\'/', $source, $matches, PREG_SET_ORDER)) {
        continue;
    }
    foreach ($matches as $attribute) {
        preg_match_all('/<\?php echo json_encode\((.*?)\); \?>/', $attribute[0], $calls);
        foreach ($calls[1] as $call) {
            $attributes++;
            $flags = preg_match('/,\s*([A-Z_| ]+)$/', $call, $flag_match) ? $flags_of($flag_match[1]) : 0;
            $value = (string) json_encode($hostile, $flags);
            if (preg_match('/[<>&\'"]/', str_replace(['{"', '":"', '","', '"}'], '', $value))) {
                $unsafe[] = substr(str_replace($root, '', $path), 1);
            }
        }
    }
}
$check($attributes >= 5, "event attributes with a record were found ({$attributes})");
$half_escaped = [];
foreach ($files as $path) {
    if (str_ends_with($path, '.php') && preg_match('/(?<!JSON_HEX_AMP \| )JSON_HEX_APOS \| JSON_HEX_QUOT\)/', (string) file_get_contents($path))) {
        $half_escaped[] = substr(str_replace($root, '', $path), 1);
    }
}
$check($half_escaped === [], 'no printed record escapes quotes but not markup: ' . implode(', ', $half_escaped));
$check($unsafe === [], 'a record in an event attribute cannot leave its text: ' . implode(', ', array_unique($unsafe)));

if ($failures > 0) {
    echo "Inline data escaping test FAILED ({$failures})\n";
    exit(1);
}
echo "Inline data escaping test passed\n";

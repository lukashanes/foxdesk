<?php

// Runs the real rich-text sanitizer and URL linkifier against hostile markup.
// includes/functions.php loads the whole application, so the functions are
// taken from its source as they are.

$root = dirname(__DIR__);
$source = (string) file_get_contents($root . '/includes/functions.php');

if (!class_exists('DOMDocument')) {
    fwrite(STDERR, "The DOM extension is required: this test must exercise safe_html_dom().\n");
    exit(1);
}

foreach (['e', 'safe_html', 'safe_html_dom', 'safe_html_url_allowed', 'safe_html_regex_fallback', 'linkify_urls'] as $function_name) {
    if (preg_match('/^function ' . $function_name . '\(.*?^\}\R/ms', $source, $match) !== 1) {
        fwrite(STDERR, 'includes/functions.php must define ' . $function_name . "().\n");
        exit(1);
    }
    eval($match[0]);
}

$failures = [];
$check = static function (bool $condition, string $message, string $output) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message . ' Output: ' . $output;
    }
};

/**
 * Each case: input, substrings that must survive, substrings that must not.
 * Matching is case-insensitive and also done on the entity-decoded output,
 * so an entity-encoded copy of a payload cannot slip through.
 */
$cases = [
    'image inside a dropped tag keeps its event handler' => [
        '<font><img src="x" onerror="alert(1)"></font>',
        [],
        ['onerror', '<img'],
    ],
    'allowed image inside a dropped tag is cleaned, not lost' => [
        '<font><img src="https://example.com/a.png" onerror="alert(1)" style="x"></font>',
        ['src="https://example.com/a.png"', 'class="rich-inline-image"'],
        ['onerror', 'style='],
    ],
    'script inside a dropped tag' => [
        '<font><script>alert(1)</script></font>',
        [],
        ['<script', 'alert(1)'],
    ],
    'link inside a dropped tag' => [
        '<center><a href="javascript:alert(1)" onclick="x()">go</a></center>',
        ['go'],
        ['javascript:', 'onclick'],
    ],
    'several dropped tags nested' => [
        '<font><font><section><b onmouseover="x()">deep</b></section></font></font>',
        ['<b>deep</b>'],
        ['onmouseover', '<font', '<section'],
    ],
    'dropped tag inside an allowed tag inside a dropped tag' => [
        '<article><p><u>ok</u><svg onload="alert(1)"><iframe src="https://evil.example/"></iframe></svg></p></article>',
        ['<u>ok</u>'],
        ['onload', '<iframe', '<svg', 'evil.example', '<article'],
    ],
    'form inside a dropped tag' => [
        '<font><form action="https://evil.example/"><input name="p"></form>text</font>',
        ['text'],
        ['<form', '<input', 'evil.example'],
    ],
    'table inside a dropped tag' => [
        '<center><table><tr><td onclick="x()">cell</td></tr></table></center>',
        ['<td>cell</td>'],
        ['onclick', '<center'],
    ],
    'comment that browsers close early' => [
        '<p>a</p><!--><img src="https://example.com/a.png" onerror="alert(1)">-->',
        ['<p>a</p>'],
        ['onerror', '<!--'],
    ],
    'comment with the alternative closing sequence' => [
        '<p>a</p><!-- x --!><img src="https://example.com/a.png" onerror="alert(1)">-->',
        ['<p>a</p>'],
        ['onerror', '<!--'],
    ],
    'ordinary comment is dropped, content stays' => [
        '<!-- note --><p>kept</p>',
        ['<p>kept</p>'],
        ['<!--', 'note'],
    ],
    'namespace-style attributes are removed like any other' => [
        '<p xml:lang="en" xmlns:probe="urn:probe" xmlns="urn:probe" title="t">text</p>',
        ['<p>text</p>'],
        ['xml', 'urn:probe', 'title='],
    ],
    'image address that could end its own attribute' => [
        '<img src=\'https://example.com/a.png?"onerror="alert(1)\' alt="x">',
        [],
        ['onerror', '<img'],
    ],
    'link address with an angle bracket' => [
        '<a href="https://example.com/?q=<!-->-->">t</a>',
        ['t'],
        ['example.com'],
    ],
    'ordinary formatting is untouched' => [
        '<p>Hi <strong>there</strong> <a href="https://example.com/x" onclick="x()">link</a></p>',
        ['<strong>there</strong>', 'href="https://example.com/x"', 'target="_blank"', 'rel="noopener noreferrer"', 'link'],
        ['onclick'],
    ],
    'link with an apostrophe in its address still works' => [
        '<a href="https://example.com/Ender\'s_Game">book</a>',
        ['href="https://example.com/Ender\'s_Game"', 'book'],
        [],
    ],
    'text of a dropped tag keeps its diacritics' => [
        '<font>Příliš žluťoučký kůň</font>',
        ['Příliš žluťoučký kůň'],
        ['<font'],
    ],
];

foreach ($cases as $name => [$input, $must_contain, $must_not_contain]) {
    $output = safe_html($input);
    $decoded = html_entity_decode($output, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    foreach ($must_contain as $needle) {
        $check(
            stripos($output, $needle) !== false || stripos($decoded, $needle) !== false,
            $name . ': expected to keep "' . $needle . '".',
            $output
        );
    }
    foreach ($must_not_contain as $needle) {
        $check(
            stripos($output, $needle) === false && stripos($decoded, $needle) === false,
            $name . ': must not contain "' . $needle . '".',
            $output
        );
    }

    // No surviving tag may carry an event handler, whatever the case above lists.
    $check(preg_match('/<[^>]*\son[a-z]+\s*=/i', $output) !== 1, $name . ': a tag still carries an event handler.', $output);
    $check(preg_match('/<\s*(script|iframe|object|embed|style)\b/i', $output) !== 1, $name . ': an active element survived.', $output);

    // Linkifying the cleaned markup must not add an event handler either.
    $linked = linkify_urls($output);
    $check(preg_match('/<[^>]*\son[a-z]+\s*=/i', $linked) !== 1, $name . ': linkify_urls() produced an event handler.', $linked);
}

// Order of the unwrapped content must not change.
$ordered = safe_html('<font>one</font> <font>two</font> <font>three</font>');
$one = strpos($ordered, 'one');
$two = strpos($ordered, 'two');
$three = strpos($ordered, 'three');
$check($one !== false && $two !== false && $three !== false && $one < $two && $two < $three, 'Unwrapped content must keep its order.', $ordered);

$check(safe_html('') === '', 'Empty input must stay empty.', safe_html(''));

// alt text: the serializer writes "<!-- ... -->" inside an attribute value
// unescaped, so angle brackets must be gone before it runs.
$alt = safe_html('<img src="https://example.com/a.png" alt="note <!-- > see https://example.org/data-probe=1 -->">');
$check(str_contains($alt, 'src="https://example.com/a.png"'), 'An image with unusual alt text must stay.', $alt);
$check(preg_match('/alt=("[^"]*[<>]|\'[^\']*[<>])/', $alt) !== 1, 'alt text must not keep angle brackets.', $alt);
$check(linkify_urls($alt) === $alt, 'A URL inside alt text must not be turned into a link.', linkify_urls($alt));

// linkify_urls() on its own: a ">" inside a quoted attribute does not end the tag.
foreach ([
    '<img src="https://example.com/a.png" alt="note > see https://example.org/x">',
    "<img src='https://example.com/a.png' alt='note > see https://example.org/x'>",
    '<img src="https://example.com/a.png" alt="it\'s > https://example.org/x">',
] as $tag) {
    $check(linkify_urls($tag) === $tag, 'linkify_urls() must leave attribute values alone.', linkify_urls($tag));
}
$text_link = linkify_urls('<p>See https://example.com/docs today, it\'s "fine".</p>');
$check(
    str_contains($text_link, '<a href="https://example.com/docs" target="_blank" rel="noopener noreferrer">https://example.com/docs</a>'),
    'URLs in text must still be linkified.',
    $text_link
);
$anchors = linkify_urls('<a href="https://example.com/x">https://example.com/x</a> and www.example.org');
$check(substr_count($anchors, '<a ') === 2, 'Existing anchors stay intact and bare text URLs are linkified once.', $anchors);

// Without the DOM extension the content is shown as plain text.
$fallback = safe_html_regex_fallback('<p>one <b onmouseover=alert(1)>bold</b></p><script>alert(2)</script><p>two &amp; &lt;three&gt;</p>');
$check(preg_match('/<(b|p|script)[\s>]/i', $fallback) !== 1 && !str_contains($fallback, 'onmouseover'), 'The fallback must not output markup from the content.', $fallback);
$check(!str_contains($fallback, 'alert(2)'), 'The fallback must drop script content.', $fallback);
$check(str_contains($fallback, 'one bold') && str_contains($fallback, 'two &amp; &lt;three&gt;'), 'The fallback must keep the text, escaped.', $fallback);
$check(preg_match('/one bold<br\b[^>]*>\s*two/', $fallback) === 1, 'The fallback must keep paragraph breaks.', $fallback);

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "safe_html sanitizer OK (" . count($cases) . " hostile inputs)\n";

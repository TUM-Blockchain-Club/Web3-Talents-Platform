<?php
/** Pure HTML helpers for add-image-alt-texts.php; no Moodle dependencies so they can be tested on their own. */

const W3T_ALT_IMG = '/<img\b[^>]*>/i';
const W3T_ALT_ATTR = '/\salt\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i';

/**
 * Lists the images of an HTML fragment in document order.
 * alt is null when the image has no usable alt text: no alt attribute, or one that only repeats the file name.
 * An empty alt ("") is kept as is, because it marks a decorative image.
 *
 * @return list<array{src: string, alt: ?string, context: string}>
 */
function w3t_alt_images(string $html): array {
    preg_match_all(W3T_ALT_IMG, $html, $matches, PREG_OFFSET_CAPTURE);
    $images = [];
    foreach ($matches[0] as [$tag, $offset]) {
        $src = preg_match('/\ssrc\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m) ? html_entity_decode(end($m)) : '';
        $alt = preg_match(W3T_ALT_ATTR, $tag, $a) ? html_entity_decode(trim($a[1], '"\'')) : null;
        $file = rawurldecode(basename((string)parse_url($src, PHP_URL_PATH)));
        if ($alt !== null && $file !== '' && (strcasecmp(trim($alt), $file) === 0
                || strcasecmp(trim($alt), pathinfo($file, PATHINFO_FILENAME)) === 0)) {
            $alt = null;
        }
        $before = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(substr($html, max(0, $offset - 600), min($offset, 600))))));
        $images[] = ['src' => $src, 'alt' => $alt, 'context' => mb_substr($before, -120)];
    }
    return $images;
}

/**
 * Sets the alt text of the images at the given positions (as numbered by w3t_alt_images) and leaves
 * every other byte of the HTML unchanged. An existing alt attribute on that image is replaced.
 *
 * @param array<int, string> $alts position => plain-text alt ("" for a decorative image)
 */
function w3t_alt_insert(string $html, array $alts): string {
    $n = -1;
    return preg_replace_callback(W3T_ALT_IMG, static function (array $m) use (&$n, $alts): string {
        $n++;
        if (!array_key_exists($n, $alts)) { return $m[0]; }
        $attr = ' alt="' . htmlspecialchars($alts[$n], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
        $tag = preg_replace(W3T_ALT_ATTR, '', $m[0]);
        return preg_replace('/^<img\b/i', '<img' . $attr, $tag, 1);
    }, $html);
}

<?php
/**
 * Shared HTML/URL sanitization, CSV formula-injection neutralization, and scalar input helpers.
 */

if (!function_exists('erp_str')) {
    function erp_str($value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}

if (!function_exists('erp_safe_url')) {
    function erp_safe_url(?string $url, bool $allowRelative = true): string
    {
        $raw = trim((string) ($url ?? ''));
        if ($raw === '') {
            return '';
        }

        // Remove ASCII control characters and zero-width characters used in scheme obfuscation.
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $raw) ?? '';
        if ($clean === '') {
            return '';
        }

        $decoded = html_entity_decode($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $probe = strtolower(preg_replace('/[\x00-\x20]+/u', '', rawurldecode($decoded)) ?? '');

        if (preg_match('/^(javascript|vbscript|data|file|about):/i', $probe)) {
            return '';
        }

        if (str_starts_with($clean, '//') || str_starts_with($clean, '\\\\')) {
            return '';
        }

        if (preg_match('#^(https?://|mailto:|tel:)#i', $clean)) {
            return $clean;
        }

        if (!$allowRelative) {
            return '';
        }

        if (str_starts_with($clean, '#') || str_starts_with($clean, '/')) {
            return $clean;
        }

        // Relative path: reject any unknown scheme prefix before the first '/', '?', or '#'.
        if (preg_match('#^[^/?\#]*:#', $probe)) {
            return '';
        }

        return $clean;
    }
}

if (!function_exists('erp_csv_safe_row')) {
    function erp_csv_safe_row(array $row): array
    {
        $out = [];
        foreach ($row as $k => $val) {
            if ($val === null) {
                $out[$k] = '';
                continue;
            }
            $s = is_scalar($val) ? (string) $val : '';
            if ($s !== '' && preg_match('/^(?:[\s]*[=+\-@]|[\t\r\n])/', $s)) {
                $s = "'" . $s;
            }
            $out[$k] = $s;
        }
        return $out;
    }
}

if (!function_exists('erp_sanitize_html')) {
    function erp_sanitize_html(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        if (!class_exists('DOMDocument')) {
            return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        }

        static $dropTree = [
            'script' => true, 'style' => true, 'iframe' => true, 'frame' => true,
            'frameset' => true, 'object' => true, 'embed' => true, 'applet' => true,
            'svg' => true, 'math' => true, 'form' => true, 'input' => true,
            'button' => true, 'textarea' => true, 'select' => true, 'option' => true,
            'meta' => true, 'link' => true, 'base' => true,
        ];
        static $allowedTags = [
            'p' => true, 'br' => true, 'div' => true, 'span' => true,
            'strong' => true, 'b' => true, 'em' => true, 'i' => true,
            'u' => true, 's' => true, 'del' => true, 'ins' => true,
            'sub' => true, 'sup' => true, 'small' => true,
            'h1' => true, 'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true,
            'ul' => true, 'ol' => true, 'li' => true, 'blockquote' => true,
            'pre' => true, 'code' => true, 'hr' => true,
            'table' => true, 'thead' => true, 'tbody' => true, 'tfoot' => true,
            'tr' => true, 'th' => true, 'td' => true,
            'a' => ['href', 'title', 'target', 'rel'],
            'img' => ['src', 'alt', 'title', 'width', 'height'],
        ];
        static $commonAttrs = ['colspan' => true, 'rowspan' => true];

        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"></head><body><div id="__erp_sanitize_root">' . $html . '</div></body></html>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $dom->getElementById('__erp_sanitize_root');
        if (!$root) {
            return '';
        }

        $cleanNode = function (DOMNode $node) use (&$cleanNode, $dom, $dropTree, $allowedTags, $commonAttrs): void {
            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }
            foreach ($children as $child) {
                if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                    $node->removeChild($child);
                    continue;
                }
                if (!($child instanceof DOMElement)) {
                    continue;
                }
                $tag = strtolower($child->tagName);
                if (isset($dropTree[$tag])) {
                    $node->removeChild($child);
                    continue;
                }

                $cleanNode($child);

                if (!isset($allowedTags[$tag])) {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }

                $tagAllowed = is_array($allowedTags[$tag]) ? array_flip($allowedTags[$tag]) : [];
                $toRemove = [];
                $toSet = [];
                foreach ($child->attributes as $attr) {
                    $aname = strtolower($attr->nodeName);
                    $aval = $attr->nodeValue;
                    if (str_starts_with($aname, 'on') || $aname === 'style') {
                        $toRemove[] = $attr->nodeName;
                        continue;
                    }
                    $allowAttr = isset($tagAllowed[$aname]) || (($tag === 'th' || $tag === 'td') && isset($commonAttrs[$aname]));
                    if (!$allowAttr) {
                        $toRemove[] = $attr->nodeName;
                        continue;
                    }
                    if ($aname === 'href') {
                        $safe = erp_safe_url($aval, true);
                        if ($safe === '') {
                            $toRemove[] = $attr->nodeName;
                        } else {
                            $toSet[$attr->nodeName] = $safe;
                        }
                    } elseif ($aname === 'src') {
                        $safe = erp_safe_url($aval, true);
                        if ($safe === '' || preg_match('#^(mailto:|tel:)#i', $safe)) {
                            $toRemove[] = $attr->nodeName;
                        } else {
                            $toSet[$attr->nodeName] = $safe;
                        }
                    } elseif ($aname === 'target') {
                        if (!in_array($aval, ['_blank', '_self'], true)) {
                            $toRemove[] = $attr->nodeName;
                        } elseif ($aval === '_blank') {
                            $toSet['rel'] = 'noopener noreferrer';
                        }
                    } elseif ($aname === 'width' || $aname === 'height' || $aname === 'colspan' || $aname === 'rowspan') {
                        if (!preg_match('/^\d+(%|px)?$/i', trim($aval))) {
                            $toRemove[] = $attr->nodeName;
                        }
                    }
                }
                foreach ($toRemove as $rn) {
                    $child->removeAttribute($rn);
                }
                foreach ($toSet as $sn => $sv) {
                    $child->setAttribute($sn, $sv);
                }
            }
        };

        $cleanNode($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }
        return trim($out);
    }
}

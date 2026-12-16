<?php
// classes/HomepageHtml.php
// HTML-Inhalte der Homepage (Seiten, Chronik, Galerie-Beschreibungen): beim Speichern filtern und in saubere Absätze
// bringen, beim Ausgeben Bildpfade ergänzen. In der Datenbank stehen Pfade als „uploads/homepage/…“ (ordnerunabhängig).

class HomepageHtml {

    /** Erlaubtes HTML: Skripte, Rahmen, Formulare, Event-Handler und javascript:-Links fallen weg */
    public static function filtern(?string $html): string {
        $html = (string)$html;
        $html = preg_replace('#<(script|style|iframe|object|embed|form|svg|math)[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<(script|style|iframe|object|embed|form|input|button|textarea|select|link|meta|base|svg|math)[^>]*/?>#is', '', $html);
        $html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = preg_replace('#(href|src)\s*=\s*(["\'])\s*(javascript|vbscript|data):[^"\']*\2#i', '$1="#"', $html);
        $html = preg_replace('#(href|src)\s*=\s*(javascript|vbscript|data):[^\s>]*#i', '$1="#"', $html);
        return $html;
    }

    /** Filtern und in Absätze bringen (<div> → <p>, leere Absätze weg, loser Text in <p>) */
    public static function sauber(?string $html): string {
        $html = self::pfadeSpeichern(self::filtern($html));
        $html = preg_replace('#<div[^>]*>#i', '<p>', $html);
        $html = str_ireplace('</div>', '</p>', $html);
        $html = preg_replace('#<p[^>]*>(\s|&nbsp;|\x{00A0}|<br\s*/?>)*</p>#iu', '', $html);
        $html = trim($html);
        if ($html === '') return '';
        $bloecke = 'p|h[1-6]|ul|ol|table|blockquote';
        $teile = preg_split("#(<(?:$bloecke)\\b[^>]*>.*?</(?:$bloecke)>)#is", $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $html = '';
        foreach ($teile as $teil) {
            if (preg_match("#^<(?:$bloecke)\\b#i", $teil)) { $html .= $teil; continue; }
            $text = preg_replace('#<br\s*/?>#i', "\n", $teil);
            foreach (preg_split("#\n\s*\n#", trim($text)) as $p) {
                if (trim(strip_tags($p)) !== '') $html .= '<p>' . nl2br(trim($p), false) . '</p>';
            }
        }
        return preg_replace('#(<br\s*/?>\s*)+</p>#i', '</p>', $html);
    }

    /** Beim Speichern: Links auf eigene Uploads ordnerunabhängig als „uploads/…“ ablegen */
    public static function pfadeSpeichern(string $html): string {
        $host = preg_quote($_SERVER['HTTP_HOST'] ?? 'localhost', '#');
        return preg_replace('#(\s(?:src|href)=["\'])(?:https?://' . $host . ')?(?:/[^"\':]*?)?/uploads/#i', '$1uploads/', $html);
    }

    /** Beim Ausgeben: „uploads/…“ → Adresse der Uploads von Syncopa (z. B. „/app/uploads/…“) */
    public static function ausgeben(?string $html, string $uploadsUrl): string {
        return preg_replace('#(\s(?:src|href)=["\'])uploads/#i', '$1' . rtrim($uploadsUrl, '/') . '/', (string)$html);
    }
}

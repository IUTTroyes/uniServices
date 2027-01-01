<?php

namespace MessageBundle\Services;

/**
 * Contenu d'un message : texte brut ou HTML (collé par l'expéditeur, ou repris d'ailleurs).
 *
 * Le HTML n'est jamais restitué tel quel : il est reconstruit à partir d'une liste blanche. Seuls les balises listées
 * (sans aucun attribut, hormis le lien d'un « a ») et du texte échappé sortent d'ici. Même résultat à l'écran et par e-mail.
 */
final class ContenuMessage
{
    private const BALISES = ['p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr'];
    /** Éléments retirés avec tout ce qu'ils contiennent ; les autres balises inconnues laissent passer leur texte. */
    private const SUPPRIMEES = ['script', 'style', 'iframe', 'frame', 'object', 'embed', 'template', 'svg', 'math', 'noscript', 'noembed', 'noframes', 'title', 'textarea', 'select', 'xmp', 'plaintext'];

    public static function estHtml(string $contenu): bool
    {
        return preg_match('~</?(?:'.implode('|', self::BALISES).')(?:\s[^<>]*)?/?>~i', $contenu) === 1;
    }

    /** HTML nettoyé, ou null si le contenu est du texte brut (à afficher alors comme tel). */
    public static function html(string $contenu): ?string
    {
        if (!self::estHtml($contenu)) {
            return null;
        }
        $document = \Dom\HTMLDocument::createFromString($contenu, \LIBXML_NOERROR, 'UTF-8');

        return $document->body === null ? '' : trim(self::enfants($document->body));
    }

    /** Version sans mise en forme, pour les aperçus (listes, widget). */
    public static function texte(string $contenu): string
    {
        $html = self::html($contenu);
        if ($html === null) {
            return $contenu;
        }
        $html = (string) preg_replace('~<(?:br|hr)>|</(?:p|div|li|h[1-6]|blockquote|pre|tr|td|th)>~', '$0 ', $html);

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
    }

    private static function enfants(\Dom\Node $noeud): string
    {
        $sortie = '';
        foreach ($noeud->childNodes as $enfant) {
            if ($enfant instanceof \Dom\Text) {
                $sortie .= self::echapper($enfant->data);
            } elseif ($enfant instanceof \Dom\Element) {
                $sortie .= self::element($enfant);
            }
        }

        return $sortie;
    }

    private static function element(\Dom\Element $element): string
    {
        $nom = strtolower((string) $element->localName);
        if (\in_array($nom, self::SUPPRIMEES, true)) {
            return '';
        }
        if (!\in_array($nom, self::BALISES, true)) {
            return self::enfants($element);
        }
        if ($nom === 'br' || $nom === 'hr') {
            return '<'.$nom.'>';
        }
        $attributs = '';
        $lien = trim((string) $element->getAttribute('href'));
        if ($nom === 'a' && preg_match('~^(?:https?://|mailto:)~i', $lien) === 1) {
            $attributs = ' href="'.self::echapper($lien).'" target="_blank" rel="noopener noreferrer"';
        }

        return '<'.$nom.$attributs.'>'.self::enfants($element).'</'.$nom.'>';
    }

    private static function echapper(string $texte): string
    {
        return htmlspecialchars($texte, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}

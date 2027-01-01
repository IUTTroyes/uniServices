<?php

namespace MessageBundle\Tests\Services;

use MessageBundle\Services\ContenuMessage;
use PHPUnit\Framework\TestCase;

class ContenuMessageTest extends TestCase
{
    public function testUnTexteBrutResteDuTexte(): void
    {
        foreach (["Bonjour,\nsi a < b alors…", 'Écrire à <jean@exemple.test>', '<inconnu>x</inconnu>'] as $texte) {
            self::assertNull(ContenuMessage::html($texte));
            self::assertSame($texte, ContenuMessage::texte($texte));
        }
    }

    public function testLeHtmlEstReconstruitSansRienDExecutable(): void
    {
        $html = (string) ContenuMessage::html('<div onclick="a()" style="x">Été <img src=x onerror=alert(1)><script>alert(2)</script><svg><a href="https://x.test">s</a></svg>'
            .'<a href="javascript:alert(3)">un</a> <a href=" https://exemple.test/?a=1&b=2" onmouseover="b()">deux</a><form><input>trois</form></div>');

        self::assertSame('<div>Été <a>un</a> <a href="https://exemple.test/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">deux</a>trois</div>', $html);
    }

    public function testLeTexteEchappeLeReste(): void
    {
        self::assertSame('<p>&lt;script&gt;</p>', ContenuMessage::html('<p>&lt;script&gt;</p>'));
    }

    public function testLApercuRetireLaMiseEnForme(): void
    {
        self::assertSame('Titre un deux & trois', ContenuMessage::texte('<h1>Titre</h1><ul><li>un</li><li>deux &amp; trois</li></ul>'));
    }
}

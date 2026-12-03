<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\DomDoc;
use Xao\Exceptions\DomDocException;

$doc = new DomDoc('trail');
$fragment = DomDoc::parseXmlToDomDocument('<stop xmlns:t="urn:trail"><t:gear id="lamp">Headlamp</t:gear></stop>');
$source = new DomDoc($fragment);
$doc->ndImportNode($source->getRoot());
$doc->ndAppendToRootNS('urn:other', 't:gear');
$doc->onElement('gear', function (DOMElement $node) use ($doc): void {
    $node->setAttribute('seen', 'yes');
    $doc->ndAppendToRoot('summary');
}, 'urn:trail');
$doc->onXPath('//g:gear[@id="lamp"]', function (DOMElement $node): void {
    $node->setAttribute('selected', 'yes');
}, ['g' => 'urn:trail']);
$doc->onElement('summary', function (): void {
    throw new RuntimeException('Matched a node added during dispatch');
});
$doc->onXPath('//g:gear/@id', function (DOMNode $attribute): void {
    if ($attribute->nodeValue !== 'lamp') {
        throw new RuntimeException('Expected the gear ID attribute');
    }
}, ['g' => 'urn:trail']);
$doc->processContentCallbacks();
$xml = $doc->toXml();
if (substr_count($xml, 'seen="yes"') !== 1 || substr_count($xml, 'selected="yes"') !== 1
    || substr_count($xml, '<summary') !== 1) {
    throw new RuntimeException('Callback changes missing or unexpected matches: ' . $xml);
}
class TrailLabels
{
    public array $labels = [];

    public function remember(DOMNode $node): void
    {
        $this->labels[] = $node->nodeValue;
    }
}

$labels = new TrailLabels();
$read = new DomDoc($fragment);
$read->onXPath('//g:gear/text()', [$labels, 'remember'], ['g' => 'urn:trail']);
$read->processContentCallbacks();
if ($labels->labels !== ['Headlamp']) {
    throw new RuntimeException('Object method did not receive selected text');
}
$other = new DomDoc('summary');
$other->processContentCallbacks();
$doc->onXPath('//[', function (): void {});
try {
    $doc->processContentCallbacks();
    throw new RuntimeException('Invalid XPath was accepted');
} catch (DomDocException $expected) {
    if ($doc->toXml() !== $xml) {
        throw new RuntimeException('Invalid rule caused partial dispatch');
    }
}
echo "content_callbacks_test: ok\n";

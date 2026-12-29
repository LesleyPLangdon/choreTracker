<?php
declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

/** The avatar catalog and the art agree: every image the catalog implies exists, and every price matches its tier. */
final class CatalogTest extends TestCase
{
    private function catalog(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__) . '/api/data/avatar-catalog.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testEveryImpliedImageExists(): void
    {
        $c = $this->catalog();
        $suffixes = array_map(fn ($b) => $b['key'] === '' ? '' : '-' . $b['key'], $c['bodies']);
        $need = ['brows-1'];
        foreach ($c['bodies'] as $b) {
            $p = $b['key'] === '' ? 'body-' : "body-{$b['key']}-";
            foreach ([...array_column($c['skins'], 'key'), 'fantasy', 'fantasy-mask'] as $skin) {
                $need[] = $p . $skin;
            }
        }
        foreach ($c['faces'] as $f) {
            array_push($need, $f, "$f-iris");
        }
        foreach ($c['hairstyles'] as $h) {
            foreach ($h['parts'] as $part) {
                $need[] = "hair-$part-{$h['key']}";
            }
        }
        $sleeves = [];
        foreach ($c['items'] as $i) {
            foreach (['', ...array_map(fn ($v) => "-$v", $i['bodyVersions'])] as $v) {
                $need[] = $i['key'] . $v;
                if ($i['details']) {
                    $need[] = $i['key'] . $v . '-details';
                }
            }
            if (in_array('accent', $i['zones'], true)) {
                $need[] = $i['key'] . '-accent';
            }
            if (isset($i['sleeve'])) {
                $sleeves[$i['sleeve']] = true;
            }
        }
        foreach (array_keys($c['poses']) as $pose) {
            $need[] = "$pose-skin";
            foreach ($suffixes as $v) {
                $need[] = "$pose-erase$v";
                foreach (array_keys($sleeves) as $st) {
                    $need[] = "$pose-sleeve-$st$v";
                    $need[] = "$pose-sleeve-" . (in_array($st, $c['ownEraseSleeves'], true) ? "$st-" : '') . "erase$v";
                }
            }
        }
        $missing = array_filter(array_unique($need), fn ($n) => !is_file(dirname(__DIR__) . "/web/avatar/img/$n.webp"));
        $this->assertSame([], array_values($missing));
    }

    public function testPricesMatchTiersAndKeysAreSound(): void
    {
        $c = $this->catalog();
        $tiers = ['basic' => 20, 'standard' => 40, 'statement' => 75, 'special' => 120];
        $slots = array_column($c['slots'], 'key');
        foreach ($c['items'] as $i) {
            $this->assertContains($i['slot'], $slots, $i['key']);
            $this->assertLessThanOrEqual(60, strlen($i['key']));
            if ($i['access'] === 'buy') {
                $this->assertSame($tiers[$i['tier']], $i['price'], $i['key']);
                $this->assertArrayHasKey($i['rank'], $c['ranks'], $i['key']);
            }
        }
        $this->assertSame($tiers['special'], $c['fantasy']['price']);
        foreach ($c['starterOutfit'] as $key) {
            $this->assertSame('free', array_column($c['items'], 'access', 'key')[$key]);
        }
    }
}

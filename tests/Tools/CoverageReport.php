<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Tests\Tools;

/** Merge native Xdebug line observations, never treating inventory hits as test hits. */
final class CoverageReport
{
    /**
     * @param list<string> $files
     * @param array<string,array<int,int>> $inventory
     * @param list<array<string,array<int,int>>> $observations
     * @return array{covered:int,executable:int,files:array<string,array{covered:int,executable:int,uncovered:list<int>}>}
     */
    public static function build(array $files, array $inventory, array $observations): array
    {
        $states = array_fill_keys($files, []);
        $add = static function (array $map, bool $test) use (&$states): void {
            foreach ($map as $file => $lines) {
                if (!array_key_exists($file,$states)) throw new \RuntimeException('Unexpected covered file: '.$file);
                foreach ($lines as $line=>$status) {
                    if (!is_int($line) || $line < 1 || !in_array($status,[-2,-1,1],true)) {
                        throw new \RuntimeException('Unexpected Xdebug line state.');
                    }
                    if ($status === -2) continue;
                    // Inventory hits only establish executability.
                    $states[$file][$line] = ($states[$file][$line] ?? false) || ($test && $status === 1);
                }
            }
        };
        $add($inventory,false);
        foreach ($observations as $map) $add($map,true);
        $result = ['covered'=>0,'executable'=>0,'files'=>[]];
        foreach ($states as $path=>$lines) {
            ksort($lines,SORT_NUMERIC);
            $missing=array_keys(array_filter($lines,static fn(bool $hit):bool=>!$hit));
            $total=count($lines);$covered=$total-count($missing);
            $result['files'][$path]=['covered'=>$covered,'executable'=>$total,'uncovered'=>$missing];
            $result['covered']+=$covered;$result['executable']+=$total;
        }
        if ($result['executable']===0) throw new \RuntimeException('No executable source lines were recorded.');
        return $result;
    }
}

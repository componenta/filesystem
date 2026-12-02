<?php

declare(strict_types=1);

use Componenta\Filesystem\BasenameGlob;

require dirname(__DIR__).'/vendor/autoload.php';

function checkGlob(string $pattern, string $name, bool $expected): void
{
    if (BasenameGlob::compile($pattern)->matches($name) !== $expected) {
        throw new RuntimeException('Unexpected glob match: '.json_encode([$pattern,$name,$expected],JSON_THROW_ON_ERROR));
    }
}

$cases = [
    ['?.txt','é.txt',true], ['?.txt','😀.txt',true], ['?.txt','é.txt',false],
    ['??.txt','é.txt',true], ['[а-я].txt','ж.txt',true], ['[а-я].txt','A.txt',false],
    ['[!a-z]','é',true], ['[^a-z]','a',false], ['[]]',' ]',false], ['[]]',']',true],
    ['[-a]','-',true], ['[a-]','-',true], ['[[]','[',true], ['[','[',true],
    ['[[:digit:]]','9',true], ['[[:digit:]]','９',false],
    ['[[:alpha:]_]','_',true], ['[[:alpha:]]','é',false],
    ['[[:alnum:]]','5',true], ['[[:alnum:]]','é',false],
    ['[[:blank:]]',"\t",true], ['[[:blank:]]','x',false],
    ['[[:cntrl:]]',"\x7f",true], ['[[:cntrl:]]',' ',false],
    ['[[:graph:]]','!',true], ['[[:graph:]]',' ',false],
    ['[[:lower:]]','a',true], ['[[:lower:]]','A',false],
    ['[[:print:]]',' ',true], ['[[:print:]]',"\n",false],
    ['[[:punct:]]','!',true], ['[[:punct:]]','z',false],
    ['[[:space:]]',"\r",true], ['[[:space:]]','x',false],
    ['[[:upper:]]','A',true], ['[[:upper:]]','a',false],
    ['[[:xdigit:]]','f',true], ['[[:xdigit:]]','g',false],
    ['*','',true], ['a**b*','ab',true], ['a*b*c','abbbbc',true], ['a*b*c','abbbbd',false],
    ['*ab*ab','abab',true], ['*ab*ab','aba',false], ['*.txt','.txt',true],
    ['*.txt','A.TXT',false], ['[!x]','*',true], ['?','',false],
    [str_repeat('*a',1000).'b',str_repeat('a',1000),false],
    [str_repeat('x',4096),str_repeat('x',4096),true],
];
$previous=setlocale(LC_CTYPE,'0');
try {
    foreach (['C','C.UTF-8','en_US.UTF-8'] as $locale) {
        if (setlocale(LC_CTYPE,$locale)===false) continue;
        foreach ($cases as [$pattern,$name,$expected]) checkGlob($pattern,$name,$expected);
    }
    setlocale(LC_CTYPE,'C');
    // Independent libc oracle for ASCII glob syntax. Seeded and reproducible.
    mt_srand(81274);
    $atoms=['a','b','c','*','?','[ab]','[!c]','[a-c]','[-a]','[[:digit:]]'];
    $alphabet='abc09-';
    for ($i=0;$i<2500;++$i) {
        $pattern='';$name='';
        for ($j=mt_rand(1,8);$j>0;--$j) $pattern.=$atoms[mt_rand(0,count($atoms)-1)];
        for ($j=mt_rand(0,12);$j>0;--$j) $name.=$alphabet[mt_rand(0,strlen($alphabet)-1)];
        checkGlob($pattern,$name,fnmatch($pattern,$name,FNM_NOESCAPE));
    }
    foreach (["\xff",'[z-a]','[[:unknown:]]','[[.a.]]','[[=a=]]'] as $invalid) {
        try {
            BasenameGlob::compile($invalid);
        } catch (InvalidArgumentException) { continue; }
        throw new RuntimeException('Invalid glob was accepted.');
    }
} finally {
    if ($previous!==false) setlocale(LC_CTYPE,$previous);
}
echo "PASS deterministic Unicode glob\n";

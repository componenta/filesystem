<?php

declare(strict_types=1);

use Componenta\Filesystem\BasenameGlob;

error_reporting(E_ALL);
set_error_handler(static function (int $severity,string $message,string $file,int $line): bool {
    if (!(error_reporting()&$severity)) return false;
    throw new ErrorException($message,0,$severity,$file,$line);
});
require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/Fixtures/PreviousBasenameGlob.php';

function checkGlob(string $pattern, string $name, bool $expected): void
{
    try {
        $actual = BasenameGlob::compile($pattern)->matches($name);
    } catch (Throwable $failure) {
        throw new RuntimeException('Valid glob unexpectedly threw: '.json_encode([$pattern,$name],JSON_THROW_ON_ERROR).' '.$failure::class.': '.$failure->getMessage());
    }
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected glob match: '.json_encode([$pattern,$name,$expected,$actual],JSON_THROW_ON_ERROR));
    }
}

// Check the smallest nonempty wildcard match first. A reversed star
// admission condition rejects it immediately, rather than hanging on a
// later literal pattern and leaving the mutation result inconclusive.
checkGlob('*','x',true);
checkGlob('*','é',true);
// A literal-bound fast path no longer exercises the generic star branch.
// Use a question-mark suffix so a reversed wildcard test fails immediately.
checkGlob('*?','xy',true);
// Mixed-token suffix admission is independent of literal-run matching.
checkGlob('*?x','éx',true);
checkGlob('*?x','éy',false);
checkGlob('*[a]x','ax',true);
checkGlob('*[a]x','ay',false);
// Check the smallest indexed-class compilation via the public outcome
// assertion before the larger oracle. An out-of-bounds scan must produce
// a test failure rather than an unclassified warning from setup.
checkGlob('['.str_repeat('a',16).']','a',true);

// Only scale repetitive stress patterns during opcode instrumentation.
// Exact public pattern-length boundary tests remain in tests/run.php.
$branchProfile = getenv('COMPONENTA_COVERAGE_BRANCHES') === '1';
$stressLength = $branchProfile ? 64 : 4096;
$alternatingCount = $branchProfile ? 32 : 1000;
if ($branchProfile) printf("BRANCH PROFILE: repeated glob length %d, alternating count %d (ordinary stress: 4096/1000)\n",$stressLength,$alternatingCount);
$cases = [
    ['?.txt','é.txt',true], ['?.txt','😀.txt',true], ['?.txt','é.txt',false],
    ['??.txt','é.txt',true], ['[а-я].txt','ж.txt',true], ['[а-я].txt','A.txt',false],
    ['[!a-z]','é',true], ['[^a-z]','a',false], ['[]]',' ]',false], ['[]]',']',true],
    ['[-a]','-',true], ['[a-]','-',true], ['[[]','[',true], ['[','[',true],
    ['[a-a]','a',true], ['[a-a]','b',false],
    ['[a:b]',':',true], ['[a.b]','.',true], ['[a=b]','=',true],
    ['[a:digit:]]','a]',true], ['[a:digit:]]','5]',false],
    ['[[:digit:x]','x',true], ['[[:digit:x]','5',false],
    ['[[:abc]','[',true], ['[[:abc]','a',true], ['[[:abc]','x',false],
    ['[a]tail[[:','atail[[:',true], ['[a]tail[[:','atail[[:x',false],
    ['[[:a:', '[[:a:', true], ['[[:a:', 'a', false],
    ['[abc','[abc',true], ['[abc','a',false],
    ['[abc]tail[xyz','atail[xyz',true], ['[abc]tail[xyz','atailx',false],
    ['[]','[]',true], ['[!]','[!]',true],
    ['[!]]',']',false], ['[!]]','x',true],
    ['[[:digit:][:alpha:]]','7',true], ['[[:digit:][:alpha:]]','z',true],
    ['[[:digit:][:alpha:]]','_',false],
    [str_repeat('[',$stressLength),str_repeat('[',$stressLength),true],
    // A closing bracket in a consumed prefix must not trigger repeated
    // scans of an otherwise unclosed suffix.
    [']'.str_repeat('[',$stressLength-1),']'.str_repeat('[',$stressLength-1),true],
    ['[a]'.str_repeat('[',$stressLength-3),'a'.str_repeat('[',$stressLength-3),true],
    // An inner named-class terminator can be consumed by an unsuccessful
    // outer class. Its own opener must still be parsed independently.
    [str_repeat('[',$stressLength-9).'[:digit:]',str_repeat('[',$stressLength-9).'d',true],
    [str_repeat('[',$stressLength-9).'[:digit:]',str_repeat('[',$stressLength-9).':',true],
    [str_repeat('[',$stressLength-9).'[:digit:]',str_repeat('[',$stressLength-9).'9',false],
    ['[[[:digit:]','[[d',true],
    ['[![:digit:]','[!d',true],
    ['[][:digit:]','[]d',true],
    [str_repeat('[',$stressLength-1).'x',str_repeat('[',$stressLength-1).'y',false],
    ['[[:digit:]]','9',true], ['[[:digit:]]','９',false],
    ['[ab][-a][[:digit:]]?','a-00',true], ['[ab][-a][[:digit:]]?','a-x0',false],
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
    ['','',true], ['','a',false], ['é','é',true], ['é',"e\u{0301}",false],
    ['😀','😀',true], ['[abc','[abc',true], ['[abc','abc',false],
    ['foo*foo','foo',false], ['foo*foo','foofoo',true],
    ['é*é','é',false], ['é**é','éé',true], ['😀*😀','😀x😀',true],
    ['😀*😀','😀',false], ['é*😀','é😀',true], ['é*😀','é😀',false],
    ['a***b','ab',true], ['a***b','axb',true], ['a***b','axc',false],
    ['a*é','bé',false], ['*😀','é😀',true], ['😀*','😀é',true],
    ['a*b*c','acb',false], ['a*b*c','abc',true],
    ['*aba*aba*','ababa',false], ['*aba*aba*','abaaba',true],
    ['a*b*bc','abcx',false], ['a*b*bc','axxbc',false], ['a*b*bc','abbc',true],
    ['*a*ab','xbab',false], ['*a*ab','xaab',true],
    ['*é*😀*é','é😀é',true], ['*é*😀*é','😀éé',false],
    ['0*0*0','000',true], ['0*0*0','00',false],
    ['a**b***c','abc',true], ['a**b***c','acb',false],
    ['*','',true], ['*a','a',true], ['*a','',false],
    ['*?','é',true], ['*?','',false], ['a*é','aé',true],
    ['a*é','é',false], ['?*?','a',false], ['?*?','ab',true],
    ['a*[!x]','aé',true], ['a*[!x]','ax',false],
    ['*a*b','acb',true], ['*a*b','ab',true], ['*a*b','b',false],
    ['*a*b','acx',false], ['a**b*','ab',true], ['a*b*c','abbbbc',true], ['a*b*c','abbbbd',false],
    ['*ab*ab','abab',true], ['*ab*ab','aba',false], ['*.txt','.txt',true],
    ['*.txt','A.TXT',false], ['[!x]','*',true], ['?','',false],
    [str_repeat('*a',$alternatingCount).'b',str_repeat('a',$alternatingCount),false],
    [str_repeat('x',$stressLength),str_repeat('x',$stressLength),true],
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
        // Windows fnmatch lacks POSIX named classes. The contract defines
        // [:digit:] as exactly the ASCII range 0-9 on every platform.
        $reference=str_replace('[[:digit:]]','[0-9]',$pattern);
        checkGlob($pattern,$name,fnmatch($reference,$name,FNM_NOESCAPE));
    }
    // Independent DP oracle over generated logical tokens; unlike fnmatch,
    // this exercises Unicode with no dependence on the installed locales.
    $atoms = ['a'=>['literal','a'],'é'=>['literal','é'],'😀'=>['literal','😀'],
        '?'=>['any',null],'*'=>['star',null],'[aé]'=>['set',['a','é']],
        '[!aé]'=>['not-set',['a','é']],'[а-я]'=>['set',['а','ж','я']]];
    $spellings=array_keys($atoms);
    $alphabet=['a','b','é','😀','а','ж','я',"\u{0301}"];
    mt_srand(391729);
    for ($i=0;$i<2500;++$i) {
        $pattern='';$tokens=[];$name='';
        for ($j=mt_rand(1,9);$j>0;--$j) {
            $atom=$spellings[mt_rand(0,count($spellings)-1)];
            $pattern.=$atom;$tokens[]=$atoms[$atom];
        }
        $chars=[];
        for ($j=mt_rand(0,12);$j>0;--$j) {
            $char=$alphabet[mt_rand(0,count($alphabet)-1)];
            $chars[]=$char;$name.=$char;
        }
        $reachable=array_fill(0,count($chars)+1,false);$reachable[0]=true;
        foreach ($tokens as [$kind,$value]) {
            $next=array_fill(0,count($chars)+1,false);
            if ($kind==='star') {
                $seen=false;
                foreach ($reachable as $position=>$hit) {
                    $seen=$seen||$hit;$next[$position]=$seen;
                }
            } else {
                foreach ($chars as $position=>$char) {
                    $accept=match ($kind) {
                        'literal'=>$char===$value,
                        'any'=>true,
                        'set'=>in_array($char,$value,true),
                        'not-set'=>!in_array($char,$value,true),
                    };
                    $next[$position+1]=$reachable[$position]&&$accept;
                }
            }
            $reachable=$next;
        }
        checkGlob($pattern,$name,$reachable[count($chars)]);
    }
    // Compare the optimized matcher to the frozen, pre-optimization
    // implementation on mixed syntax, including malformed character classes.
    // Keep this separate from the independent libc and DP oracles above.
    mt_srand(764321);
    $atoms=['a','b','é','😀','*','?','[','[!','[]','[a-c]','[[:digit:]]',
        '[[:unknown:]]','[z-a]','[.','[=','[:digit:]','[!a]','[а-я]',']',':'];
    $names=['a','b','é','😀','ж','0','9','[',']','*','?','-',':'];
    $differentialCount=$branchProfile?500:12000;
    for ($i=0;$i<$differentialCount;++$i) {
        $pattern='';$name='';
        for ($j=mt_rand(0,9);$j>0;--$j) $pattern.=$atoms[mt_rand(0,count($atoms)-1)];
        for ($j=mt_rand(0,12);$j>0;--$j) $name.=$names[mt_rand(0,count($names)-1)];
        if ($i%29===0) $name.="\xff";
        if ($i%97===0) $pattern.="\xff";
        $outcomes=[];
        foreach ([\Componenta\Filesystem\PreviousBasenameGlob::class,BasenameGlob::class] as $implementation) {
            try { $outcomes[]=['ok',$implementation::compile($pattern)->matches($name)]; }
            catch (Throwable $failure) { $outcomes[]=['error',$failure::class,$failure->getMessage()]; }
        }
        if ($outcomes[0]!==$outcomes[1]) {
            throw new RuntimeException('Glob differential mismatch: '.var_export([$pattern,$name,$outcomes],true));
        }
    }
    printf("PASS previous matcher differential: %d cases\n",$differentialCount);

    // Dedicated literal-run differential: construct guaranteed hits and
    // independent arbitrary names, including overlapping runs and UTF-8.
    $literalAtoms=['a','b','0','é','😀',']','-'];
    mt_srand(418691);
    $literalCases=$branchProfile?100:5000;
    for ($i=0;$i<$literalCases;++$i) {
        $parts=[];$name='';
        for ($j=0,$count=mt_rand(3,8);$j<$count;++$j) {
            $part='';
            for ($k=mt_rand(0,5);$k>0;--$k) $part.=$literalAtoms[mt_rand(0,count($literalAtoms)-1)];
            $parts[]=$part;
            if ($j!==0) $name.=str_repeat('é',mt_rand(0,3));
            $name.=$part;
        }
        $pattern=implode(str_repeat('*',mt_rand(1,3)),$parts);
        checkGlob($pattern,$name,true);
        $other='';
        for ($j=mt_rand(0,30);$j>0;--$j) $other.=$literalAtoms[mt_rand(0,count($literalAtoms)-1)];
        $old=\Componenta\Filesystem\PreviousBasenameGlob::compile($pattern);
        checkGlob($pattern,$other,$old->matches($other));
    }
    printf("PASS literal-run differential: %d cases\n",2*$literalCases);

    if (!$branchProfile) {
        // Compile while the engine is healthy; a later limit change must not
        // cause an exact literal match to bypass subject admission.
        $literalPairs=[];
        foreach (['','a','é','😀','[abc','*','**','a*','*é','a**b','😀*😀','a*b*c','*é*😀*é'] as $literal) {
            $literalPairs[]=[$literal,\Componenta\Filesystem\PreviousBasenameGlob::compile($literal),BasenameGlob::compile($literal)];
        }
        $oldBacktrack=ini_get('pcre.backtrack_limit');
        $oldRecursion=ini_get('pcre.recursion_limit');
        try {
            foreach (['0','1','2','10','100'] as $limit) {
                if (ini_set('pcre.backtrack_limit',$limit)===false) continue;
                foreach (['0','1','10','100'] as $recursion) {
                    if (ini_set('pcre.recursion_limit',$recursion)===false) continue;
                    foreach ($literalPairs as [$literal,$old,$new]) {
                        foreach ([$literal,$literal.'x',"\xff"] as $name) {
                            $results=[];
                            foreach ([$old,$new] as $glob) {
                                try { $results[]=['ok',$glob->matches($name)]; }
                                catch (Throwable $failure) { $results[]=['error',$failure::class,$failure->getMessage()]; }
                            }
                            if ($results[0]!==$results[1]) throw new RuntimeException('Constrained PCRE literal mismatch: '.var_export([$limit,$recursion,$literal,$name,$results],true));
                        }
                    }
                }
            }
        } finally {
            if ($oldBacktrack!==false) ini_set('pcre.backtrack_limit',$oldBacktrack);
            if ($oldRecursion!==false) ini_set('pcre.recursion_limit',$oldRecursion);
        }
    } else {
        echo "BRANCH PROFILE: PCRE configuration-changing probes run in ordinary/line/mutation suites only\n";
    }

    // Large classes exercise unordered overlapping ranges, singleton gaps,
    // duplicates and negation independently of the frozen implementation.
    $cp=static fn(int $n):string=>json_decode(sprintf('"\\u%04x"',$n),true,512,JSON_THROW_ON_ERROR);
    $pieces=[];$allowed=[];
    for ($i=0;$i<128;++$i) {
        $n=0x0400+4*$i;
        $pieces[]=$cp($n).'-'.$cp($n+1);
        $allowed[$cp($n)]=true;$allowed[$cp($n+1)]=true;
        if ($i%3===0) $pieces[]=$cp($n).'-'.$cp($n+2);
        if ($i%3===0) $allowed[$cp($n+2)]=true;
    }
    $body=implode('',array_reverse($pieces)).implode('',array_slice($pieces,0,12));
    foreach ([false,true] as $negated) {
        $pattern='['.($negated?'!':'').$body.']';
        $compiled=BasenameGlob::compile($pattern);
        $previousGlob=\Componenta\Filesystem\PreviousBasenameGlob::compile($pattern);
        for ($n=0x03ff;$n<=0x0601;++$n) {
            $char=$cp($n);
            $expected=isset($allowed[$char])!==$negated;
            if ($compiled->matches($char)!==$expected || $previousGlob->matches($char)!==$expected) {
                throw new RuntimeException('Large class membership mismatch at U+'.dechex($n));
            }
        }
        foreach (['0','a','😀'] as $char) checkGlob($pattern,$char,$negated);
    }
    // The sorted first interval contains a later, smaller interval.
    // Leaving the latter unmerged would break endpoint monotonicity and
    // can make binary search miss a character inside the broad interval.
    $nested=$cp(0x700).'-'.$cp(0x701).$cp(0x400).'-'.$cp(0x430)
        .$cp(0x401).'-'.$cp(0x402);
    for ($i=0;$i<20;++$i) $nested.=$cp(0x500+3*$i);
    foreach ([false,true] as $negated) {
        $pattern='['.($negated?'!':'').$nested.']';
        foreach ([0x400,0x401,0x402,0x420,0x430,0x500,0x700] as $n) checkGlob($pattern,$cp($n),!$negated);
        foreach ([0x3ff,0x431,0x501,0x702] as $n) checkGlob($pattern,$cp($n),$negated);
    }
    // Independent scalar-value oracle across all UTF-8 byte lengths.
    // In particular, test the scalar gap around surrogates, noncharacters,
    // the supplementary planes and the maximum Unicode scalar.
    $scalar=static function(int $n):string{
        if($n<0||$n>0x10ffff||($n>=0xd800&&$n<=0xdfff))throw new LogicException('Invalid scalar fixture.');
        if($n<0x80)return chr($n);
        if($n<0x800)return chr(0xc0|($n>>6)).chr(0x80|($n&63));
        if($n<0x10000)return chr(0xe0|($n>>12)).chr(0x80|(($n>>6)&63)).chr(0x80|($n&63));
        return chr(0xf0|($n>>18)).chr(0x80|(($n>>12)&63)).chr(0x80|(($n>>6)&63)).chr(0x80|($n&63));
    };
    $intervals=[
        [0x21,0x24],[0x30,0x39],[0x41,0x5a],[0x61,0x7a],[0x7e,0x81],
        [0xa0,0xa5],[0x400,0x405],[0x7fe,0x801],[0x900,0x905],
        [0x20ac,0x20ad],[0xd7fe,0xe001],[0xe100,0xe102],[0xfffe,0x10001],
        [0x10400,0x10405],[0x1f600,0x1f605],[0x20000,0x20005],
        [0x10fffd,0x10ffff],
    ];
    $classBody='';$probeScalars=[];
    foreach(array_reverse($intervals) as [$lo,$hi]){
        $classBody.=$scalar($lo).'-'.$scalar($hi);
        array_push($probeScalars,$lo-1,$lo,$lo+1,$hi-1,$hi,$hi+1);
    }
    mt_srand(812490);
    for($i=0;$i<($branchProfile?100:2000);++$i)$probeScalars[]=mt_rand(0,0x10ffff);
    $scalarChecks=0;
    foreach([false,true] as $negated){
        $pattern='['.($negated?'!':'').$classBody.']';
        $current=BasenameGlob::compile($pattern);
        $previousScalarGlob=\Componenta\Filesystem\PreviousBasenameGlob::compile($pattern);
        foreach($probeScalars as $n){
            if($n<0||$n>0x10ffff||($n>=0xd800&&$n<=0xdfff))continue;
            $inside=false;
            foreach($intervals as [$lo,$hi]){
                if($n>=$lo&&$n<=$hi){$inside=true;break;}
            }
            $char=$scalar($n);$expected=$inside!==$negated;
            if($current->matches($char)!==$expected||$previousScalarGlob->matches($char)!==$expected){
                throw new RuntimeException('Cross-plane range mismatch at U+'.dechex($n));
            }
            ++$scalarChecks;
        }
    }
    // Invalid byte sequences must be rejected before all matching shortcuts.
    foreach(["\xc0\x80","\xe0\x80\x80","\xed\xa0\x80","\xf4\x90\x80\x80","\xf5\x80\x80\x80","\xf0\x9f","\x80"] as $invalidBytes){
        foreach(['a','*','a*','*a*b','*?x','[a-z]'] as $pattern){
            try{
                BasenameGlob::compile($pattern)->matches('a'.$invalidBytes.'b');
                throw new RuntimeException('Invalid UTF-8 was accepted by '.$pattern);
            }catch(\Componenta\Filesystem\Exception\InvalidOperationException){}
        }
    }
    printf("PASS cross-plane glob scalar oracle: %d checks\n",$scalarChecks);

    // A large class consisting of overlapping intervals collapses to a
    // small linear search, not an empty set or a truncated interval.
    $overlap='['.str_repeat('c-h',20).'a-dg-z]';
    foreach (['a','b','c','h','z'] as $char) checkGlob($overlap,$char,true);
    foreach (['0','A','é'] as $char) checkGlob($overlap,$char,false);
    checkGlob('['.str_repeat('a',32).']','a',true);
    checkGlob('['.str_repeat('a',32).']','b',false);

    $suffix=str_repeat('a',$branchProfile?32:1024).'b';
    checkGlob('*'.$suffix,str_repeat('a',$stressLength-1).'b',true);
    checkGlob('*'.$suffix,str_repeat('a',$stressLength),false);
    checkGlob('x*'.$suffix,'y'.str_repeat('a',$stressLength-2).'b',false);

    foreach (['*','abc','é','[abc','','a*','*é','a**b','😀*😀'] as $validPattern) {
        try {
            BasenameGlob::compile($validPattern)->matches("\xff");
            throw new RuntimeException('Invalid UTF-8 basename was accepted.');
        } catch (\Componenta\Filesystem\Exception\InvalidOperationException) {}
    }
    foreach (["\xff",'[z-a]','[[:unknown:]]','[[.a.]]','[[=a=]]','[[.a.','[[=a=',str_repeat('[',32).'[:unknown:]',']'.str_repeat('[',32).'[.a.'] as $invalid) {
        try {
            BasenameGlob::compile($invalid);
        } catch (InvalidArgumentException) { continue; }
        throw new RuntimeException('Invalid glob was accepted.');
    }
} finally {
    if ($previous!==false) setlocale(LC_CTYPE,$previous);
}
echo "PASS deterministic Unicode glob\n";

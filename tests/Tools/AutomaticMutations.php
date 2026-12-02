<?php

declare(strict_types=1);

namespace Componenta\Filesystem\Tests\Tools;

/**
 * Enumerates single-token behavioral mutations across all production PHP files.
 * Offsets are byte offsets, never regular-expression replacements.
 */
final class AutomaticMutations
{
    /** @return array<string,string> */
    public static function operators(): array
    {
        return [
            '==='=>'!==', '!=='=>'===',
            '=='=>'!=', '!='=>'==', '<>'=>'==',
            '<'=>'<=', '<='=>'<', '>'=>'>=', '>='=>'>',
            '&&'=>'||', '||'=>'&&',
            'and'=>'or', 'or'=>'and',
            '!'=>'',
        ];
    }

    /** @return list<array{id:string,file:string,line:int,offset:int,before:string,after:string}> */
    public static function inSource(string $file,string $source): array
    {
        $operators=self::operators();
        $result=[];
        $ids=[T_IS_IDENTICAL,T_IS_NOT_IDENTICAL,T_IS_EQUAL,T_IS_NOT_EQUAL,T_IS_SMALLER_OR_EQUAL,T_IS_GREATER_OR_EQUAL,T_BOOLEAN_AND,T_BOOLEAN_OR,T_LOGICAL_AND,T_LOGICAL_OR,ord('<'),ord('>'),ord('!')];
        foreach(\PhpToken::tokenize($source,TOKEN_PARSE) as $token){
            if(!in_array($token->id,$ids,true))continue;
            $operator=strtolower($token->text);
            if(!array_key_exists($operator,$operators))continue;
            $result[]=[
                'id'=>$file.':'.$token->line.':'.$token->pos,
                'file'=>$file,'line'=>$token->line,'offset'=>$token->pos,
                'before'=>$token->text,'after'=>$operators[$operator],
            ];
        }
        return $result;
    }

    /** @return list<array{id:string,file:string,line:int,offset:int,before:string,after:string}> */
    public static function inventory(string $root): array
    {
        $files=[];
        foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/src',\FilesystemIterator::SKIP_DOTS)) as $file){
            if($file->isLink())throw new \RuntimeException('Source symlinks are not supported.');
            if($file->isFile()&&$file->getExtension()==='php')$files[]=$file->getPathname();
        }
        sort($files,SORT_STRING);
        $result=[];
        foreach($files as $file){
            $source=file_get_contents($file);
            if($source===false)throw new \RuntimeException('Cannot read mutation source.');
            foreach(self::inSource(substr($file,strlen($root)+1),$source) as $mutation)$result[]=$mutation;
        }
        return $result;
    }

    /** Bind all shards to the same source, tests, installed dependency metadata and PHP version. */
    public static function fingerprint(string $root,array $inventory): string
    {
        $hash=hash_init('sha256');
        hash_update($hash,PHP_VERSION."\0".json_encode($inventory,JSON_THROW_ON_ERROR)."\0");
        $files=[];
        foreach(['src','tests'] as $directory){
            foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$directory,\FilesystemIterator::SKIP_DOTS))as $file){
                if($file->isLink())throw new \RuntimeException('Source/test symlinks are not supported.');
                if($file->isFile())$files[substr($file->getPathname(),strlen($root)+1)]=$file->getPathname();
            }
        }
        foreach(['composer.json','composer.lock','vendor/composer/installed.json'] as $relative){
            if(is_file($root.'/'.$relative))$files[$relative]=$root.'/'.$relative;
        }
        foreach(['AutomaticMutations.php','mutation-auto.php','mutation-auto-report.php']as $tool)$files['@tool/'.$tool]=__DIR__.'/'.$tool;
        ksort($files,SORT_STRING);
        foreach($files as $relative=>$path){
            $digest=hash_file('sha256',$path);
            if($digest===false)throw new \RuntimeException('Cannot fingerprint audit inputs.');
            hash_update($hash,$relative."\0".$digest."\n");
        }
        return hash_final($hash);
    }

    public static function apply(string $source,array $mutation): string
    {
        if(substr($source,$mutation['offset'],strlen($mutation['before']))!==$mutation['before']){
            throw new \RuntimeException('Mutation source changed: '.$mutation['id']);
        }
        return substr_replace($source,$mutation['after'],$mutation['offset'],strlen($mutation['before']));
    }

    /** Separate observable PHP runtime failure from assertion/domain rejection and infrastructure uncertainty. */
    public static function classify(int $exit,string $output): string
    {
        if($exit===0)return 'passed';
        if($exit!==255)return 'inconclusive';
        if(preg_match('/(?:PHP )?Fatal error:\s+Uncaught (?:Error|ErrorException):/',$output)===1)return 'runtime-error';
        if(preg_match('/(?:PHP )?Fatal error:\s+Uncaught (?:RuntimeException|LogicException|InvalidArgumentException|TypeError|Componenta\\\\[^:\r\n]+):/',$output)===1)return 'killed';
        return 'inconclusive';
    }

    /** @return list<string> All suites, with observed line/file hits first. */
    public static function orderedSuites(array $suites,array $suiteHits,array $mutation): array
    {
        $groups=[[],[],[]];
        foreach($suites as $suite){
            $lines=$suiteHits[$suite][$mutation['file']]??[];
            $groups[isset($lines[$mutation['line']])?0:($lines!==[]?1:2)][]=$suite;
        }
        return array_merge(...$groups);
    }
}

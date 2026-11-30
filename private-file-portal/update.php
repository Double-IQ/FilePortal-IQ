<?php
declare(strict_types=1);
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$isHttps,'httponly'=>true,'samesite'=>'Lax']);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
const RELEASE_API='https://api.github.com/repos/Double-IQ/FilePortal-IQ/releases/latest';
const RELEASE_PREFIX='https://github.com/Double-IQ/FilePortal-IQ/releases/download/';
const UPDATE_FILES=['index.php','stats.php','update.php','VERSION','manifest.json'];
function respond(int $s,array $p):never{http_response_code($s);echo json_encode($p,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function httpGet(string $url,int $max=12000000):string{
 if(!function_exists('curl_init'))throw new RuntimeException('PHP cURL extension is required for updates.');
 $c=curl_init($url);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>3,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>90,CURLOPT_USERAGENT=>'FilePortal-IQ-Updater',CURLOPT_HTTPHEADER=>['Accept: application/vnd.github+json','X-GitHub-Api-Version: 2022-11-28'],CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS]);
 $body=curl_exec($c);$code=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);$effective=(string)curl_getinfo($c,CURLINFO_EFFECTIVE_URL);$err=curl_error($c);curl_close($c);
 if(!is_string($body)||$code<200||$code>=300)throw new RuntimeException('GitHub request failed ('.$code.'). '.$err);
 if(strlen($body)>$max)throw new RuntimeException('Update download exceeded the permitted size.');
 if(!in_array((string)parse_url($effective, PHP_URL_HOST), ['api.github.com','github.com','release-assets.githubusercontent.com'], true) || parse_url($effective, PHP_URL_SCHEME) !== 'https')throw new RuntimeException('Unexpected download destination.');
 return $body;
}
function releaseInfo():array{
 $j=json_decode(httpGet(RELEASE_API,500000),true);if(!is_array($j)||empty($j['tag_name'])||!is_array($j['assets']??null))throw new RuntimeException('No valid published GitHub release was returned.');
 $zip=null;$sum=null;foreach($j['assets'] as $a){if(($a['name']??'')==='FilePortal-IQ.zip')$zip=$a;if(($a['name']??'')==='SHA256SUMS.txt')$sum=$a;}
 foreach([$zip,$sum] as $a)if(!is_array($a)||!str_starts_with((string)($a['browser_download_url']??''),RELEASE_PREFIX))throw new RuntimeException('Published release is missing a required official asset.');
 return ['tag'=>$j['tag_name'],'name'=>$j['name']??$j['tag_name'],'notes'=>$j['body']??'','date'=>$j['published_at']??'','zip'=>$zip['browser_download_url'],'sum'=>$sum['browser_download_url']];
}
function currentVersion():string{$p=__DIR__.'/VERSION';return is_file($p)?trim((string)file_get_contents($p)):'0.0.0';}
function vk(string $v):string{return ltrim($v,'vV');}
if(empty($_SESSION['portal_authenticated']))respond(401,['ok'=>false,'message'=>'Please sign in to use the updater.']);
try{
 if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&($_GET['action']??'')==='check'){$r=releaseInfo();$v=currentVersion();respond(200,['ok'=>true,'current'=>$v,'latest'=>$r['tag'],'available'=>vk($r['tag'])!==vk($v),'name'=>$r['name'],'notes'=>$r['notes'],'published_at'=>$r['date']]);}
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||($_POST['action']??'')!=='install')respond(400,['ok'=>false,'message'=>'Invalid updater request.']);
 if(!isset($_POST['csrf'],$_SESSION['csrf'])||!hash_equals((string)$_SESSION['csrf'],(string)$_POST['csrf']))respond(403,['ok'=>false,'message'=>'Session expired. Refresh and try again.']);
 $r=releaseInfo();if(vk($r['tag'])===vk(currentVersion()))respond(200,['ok'=>true,'message'=>'Portal is already up to date.','version'=>$r['tag']]);
 if(!class_exists('ZipArchive'))throw new RuntimeException('PHP ZIP extension is required to install updates.');
 $sum=httpGet($r['sum'],100000);if(!preg_match('/^([a-f0-9]{64})\s+\*?FilePortal-IQ\.zip\s*$/mi',$sum,$m))throw new RuntimeException('Release checksum file is invalid.');
 $bytes=httpGet($r['zip'],12000000);if(!hash_equals(strtolower($m[1]),hash('sha256',$bytes)))throw new RuntimeException('Update package failed SHA-256 verification.');
 $data=__DIR__.'/data';if(!is_dir($data)&&!@mkdir($data,0750,true))throw new RuntimeException('Could not create protected update storage.');
 if(!is_file($data.'/.htaccess'))@file_put_contents($data.'/.htaccess',"Require all denied\n");
 $work=$data.'/.update-'.bin2hex(random_bytes(8));if(!@mkdir($work,0700))throw new RuntimeException('Could not create update workspace.');
 $zp=$work.'/package.zip';if(@file_put_contents($zp,$bytes,LOCK_EX)===false)throw new RuntimeException('Could not save update package.');
 $z=new ZipArchive();if($z->open($zp)!==true)throw new RuntimeException('Update package is not a valid ZIP.');
 $staged=[];for($i=0;$i<$z->numFiles;$i++){$s=$z->statIndex($i);$entry=is_array($s)?(string)$s['name']:'';if($entry===''||str_contains($entry,'..')||str_starts_with($entry,'/')||str_contains($entry,'\\')){$z->close();throw new RuntimeException('Unsafe path in update package.');}if(str_ends_with($entry,'/'))continue;$rel=str_starts_with($entry,'private-file-portal/')?substr($entry,20):$entry;if(!in_array($rel,UPDATE_FILES,true))continue;$contents=$z->getFromIndex($i);if(!is_string($contents)){$z->close();throw new RuntimeException('Could not read update file.');}$p=$work.'/'.$rel;if(@file_put_contents($p,$contents,LOCK_EX)===false){$z->close();throw new RuntimeException('Could not stage update file.');}$staged[$rel]=$p;}
 $z->close();foreach(UPDATE_FILES as $f)if(!isset($staged[$f]))throw new RuntimeException('Update package is incomplete: '.$f);
 $manifest=json_decode((string)file_get_contents($staged['manifest.json']),true);if(!is_array($manifest)||($manifest['version']??'')!==$r['tag'])throw new RuntimeException('Package version does not match release.');
 $backup=$work.'/backup';if(!@mkdir($backup,0700))throw new RuntimeException('Could not create rollback backup.');$backed=[];$changed=[];
 foreach(UPDATE_FILES as $f){$dest=__DIR__.'/'.$f;if(is_file($dest)){if(!@copy($dest,$backup.'/'.$f))throw new RuntimeException('Could not back up '.$f.'. No files changed.');$backed[]=$f;}}
 try{foreach(UPDATE_FILES as $f){$dest=__DIR__.'/'.$f;$mode=is_file($dest)?(fileperms($dest)&0777):0644;$tmp=$dest.'.update-'.bin2hex(random_bytes(4));if(!@copy($staged[$f],$tmp)||!@chmod($tmp,$mode)||!@rename($tmp,$dest)){@unlink($tmp);throw new RuntimeException('Could not install '.$f.'.');}$changed[]=$f;} $installed=trim((string)file_get_contents(__DIR__.'/VERSION'));if(vk($installed)!==vk($r['tag']))throw new RuntimeException('Installed version verification failed.');}
 catch(Throwable $x){foreach(array_reverse($changed) as $f){if(in_array($f,$backed,true))@copy($backup.'/'.$f,__DIR__.'/'.$f);else @unlink(__DIR__.'/'.$f);}throw new RuntimeException('Update failed; previous application files were restored. '.$x->getMessage());}
 @unlink($zp);foreach($staged as $p)@unlink($p);respond(200,['ok'=>true,'message'=>'Update installed successfully.','version'=>$installed,'backup'=>'data/'.basename($work).'/backup']);
}catch(Throwable $e){respond(500,['ok'=>false,'message'=>$e->getMessage()]);}

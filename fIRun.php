<?php
/*
getCurrentCommand() 	Возвращает команду запуска скрипта 
function IRun($ownCmdline='')	Return true if the process with same command line is run.

*/

function getCurrentCommand() {
/* Возвращает команду запуска скрипта. 
Разумеется, из под сервера оно вернёт что-нибудь типа /usr/sbin/apache2 tilefromsource.php -z12 -x2371 -y1160 -rOpenTopoMap
поэтому узнать $phpCLIexec иначе, чем в cli не получится.
работает и в busybox
*/
return str_replace("\0",' ',shell_exec('cat /proc/'.posix_getpid().'/cmdline'));
};


function IRun($searchStr='',$fullString=false){
/* Return true if the process with same command line is run.
Must be work in busybox.

В docker image  thecodingmachine/docker-images-php $phpCLIexec===php, но реально запускается /usr/bin/real_php

Выглядит более надёжным в смысле совместимости с вариантами linux
такое решение:
// Проверяем, не запущен ли уже такой процесс
// Открываем/создаём файл, потом пытаемся захватить его в исключительное пользование
// Если это уже сделал другой экземпляр - не получится.
// Должно работать везде, и в busybox тоже.
$fp = fopen("$jobsDir/loaderShed.lock", 'c');
if (!flock($fp, LOCK_EX | LOCK_NB)) {	// Попытка захватить эксклюзивный блок навсегда (LOCK_NB, зачем?)
	echo "I'm already ruunning, exiting.\n";
	exit(1);
};
ftruncate($fp, 0);
fwrite($fp, getmypid());
//file_put_contents("$jobsDir/loaderShed.lock", getmypid()); 	// однако, так тоже работает. file_put_contents не открывает файл, если он уже открыт?
....
flock($fp, LOCK_UN);
fclose($fp);

Однако, никакой flock не мешает просто удалить флаг-файл. И тогда можно запустить второй экземпляр.
*/
if($searchStr) {
	$searchStr = str_replace("'",'',$searchStr);	// нужно убрать одинарные кавычки, потому что их не будет в ps ax. strtr не заменяет на пустую строку? Это потому, что длина из и в должна быть одинакова.
	$searchStr = preg_replace('/ +/',' ',$searchStr);	// множественных пробелов тоже не будет
}
else $searchStr = trim(getCurrentCommand());
//error_log("[IRun] searchStr=$searchStr;");
$ownPid = posix_getpid();
$psList = array();
//exec('ps ax | grep "'.$searchStr.'"',$psList);
// grep страдает от специальных символов, и экранирование не помогает.
// В то же время и cat /proc/ и ps ax удаляют одиночные кавычки.
exec('ps ax',$psList);	
//echo "psList:";print_r($psList);echo"\n"; //exit;
$found = false;
foreach($psList as $str) {
	$pos = strpos($str,$searchStr);
	if($pos === false) continue;
	if($fullString and ($pos+strlen($searchStr) < strlen($str))) continue;	// т.е., ownCmdline является подстрокой
	if(strpos($str,(string)$ownPid)!==false) continue;
	if(strpos($str,' sh')!==false) continue;
	if(strpos($str,' bash')!==false) continue;
	if(strpos($str,'ps ax')!==false) continue;
	if(strpos($str,'grep')!==false) continue;
	//echo "[IRun] str=$str;\n";
	$found = true;
};
return $found;
}; // end function IRun

?>

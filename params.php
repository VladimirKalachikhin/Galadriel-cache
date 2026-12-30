<?php
/* 
Пути и параметры
Options and paths 
*/
// Общие параметры Common
// Пути paths
// Путь к GaladrielCache в смысле html
$tileCacheServerPath = '/tileproxy'; 	// web path to GaladrielCache
//	Хранилище тайлов, каталог в файловой системе. Обычно -- ссылка на специальный раздел.
$tileCacheDir = 'tiles'; 	// tile storage directory, in filesystem. Link is good idea.
//	Каталог описаний источников карт, в файловой системе
$mapSourcesDir = 'mapsources'; 	// map sources directory, in filesystem.
// Параметры options
// 	Число попыток скачать тайл, прежде чем он будет считаться отсутствующим
$maxTry = 3; 	// number of tryes to download tile from source
// 	Пауза между попытками скачать тайл, сек.
$tryTimeout = 3; 	// pause between try to download tile from source, sec
// 	Время ожидания ответа источника тайла, сек.
$getTimeout = 60; 	// timeout tile source response, sec
// 	Пауза между запросами, если обнаружено отсутствие связи
$noInternetTimeout = 20; 	// no try the source this time if no internet connection found, sec

// Глобальный прокси -- для всех источников
//$globalProxy = 'tcp://127.0.0.1:8118'; 	// Global Proxy. May be the tor, for example. If not defined - not used.

// Глобальный список мусорных тайлов. Тайлы с такой суммой crc32 заменяются пустыми, но будет предпринята попытка их получить снова через $noTileReTry

// crc32 of junk tiles '00000000' zero length file and '0940c426' empty png are not trash!
$globalTrash = array(
'f821973a',	// белый тайл. Борьба с русскими?
'a5da4659',	// белый тайл
'af8e80fa'	// прозрачный тайл.
);

// Загрузчик Tile loader.
// Пути paths
// 	Путь к каталогу заданий планировщика, в файловой системе
$jobsDir = 'loaderJobs'; 	// loader jobs directory, in filesystem. Check the user rights to this directory. Need to read/write for loaderSched.php
// 	Путь к каталогу заданий загрузчика, в файловой системе 
$jobsInWorkDir = "$jobsDir/inWork"; 	// current jobs directory.  Check the user rights to this directory. Need to read/write for loaderSched.php and loader.php
// Параметры options
// 	Количество одновременно запускаемых загрузчиков
$maxLoaderRuns = 15; 	// simultaneously working loader tasks. Set at least 2 to avoid blocking download by bad source.
// 	Загрузчик скачивает тайлы до масштаба включительно
$loaderMaxZoom = 16; 	// loader download tiles to this zoom only, not to map or default $maxZoom
// 	Предварительная загрузка тайлов большего масштаба запускается при просмотре тайла указанного масштаба
$aheadLoadStartZoom = 14; // start of the ahead loading from this zoom 

// Ситемные параметры System
// Список адресов, обращение с которых позволяет иметь полные (белый список, white list)
// или ограниченные (чёрный список, black list) возможности.
// Отсутствие этой переменной означает полные возможности у всех.
// Используется только в cacheControl.php.
// В принципе, оно должно заимствоваться из конфигурации gpsdPROXY, но непонятно, как. Возможно, надо, наконец,
// сделать единый центр параметров и конфигурации.
$grantsAddrList = array(
'whitelist',
array(
	'127.0.0.1','192.168.10.2-192.168.10.100','192.168.10.102'
)
);
// Вызов php из командной строки
// Определить команду php можно так:
//	$phpCLIexec = trim(explode(' ',trim(shell_exec("ps -p ".(getmypid())." -o command=")))[0]);	// из PID системной командой получаем командную строку и берём первый отделённый пробелом элемент. Считаем, что он - команда запуска php. Должно работать и в busybox.
// но но только в cli. tiles.php запускается из-под Apache2, и оттуда невозможно узнать,
// какая строка запуска cli php.
//$phpCLIexec = 'php-cli'; 	// php-cli executed name on your OS
$phpCLIexec = 'php'; 	// php-cli executed name on your OS
?>

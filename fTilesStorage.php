<?php
/* Стандартные функции получения/записи тайла из/в локальное хранилище - кеша, mbtiles, etc.
Standard functions for getting/writing tiles from/to local storage - cache, mbtiles, etc.

Файловое хранилище
File storage

getTileFromFile($r,$z,$x,$y,$options=array())
putTileToFile($r,$z,$x,$y,$options=array())


Хранилище SQLite: mbtiles, oruxmaps(?)
SQLite storage:  mbtiles, oruxmaps

getTileFromSQLite($r,$z,$x,$y,$options=array())
putTileToSQLite($mapName,$imgArray,$trueTile=array(),$options=array())
SQLiteWrapper($mapName,$request,$data=array())


Функции обработки картинки для сохранения
Common image prepare function for save to storage

function splitToTiles($originalImg,$z,$x,$y,$ext='png') - режет картину (размерами, кратными тайлу) на тайлы
function requestedTileInfo($imgArray)
function requestedTileFirst($z,$x,$y,$ext,$imgArray)

*/

// Файловое хранилище
// File storage

function getTileFromFile($r,$z,$x,$y,$options=array(),$getFromSourceProc='tilefromsource.php'){
/*
Options:
$options['checkonly']		checks is the tile exist. No tile return.
$options['needToRetrieve']	checks whether the tile needs to be  retrieve from source. May or may not return a tile.
$options['layer'] = (string)$layer	get tile from path $r/$layer/
$options['getFromSourceProc'] run `getFromSourceProc` instead tilefromsource.php
Return:
{'img':$img, '':...}
$img = null - no tile present
This array _extract_ed to variables 
*/
global $ext,$ttl,$freshOnly,$bounds,$noTileReTry,$getURL;	// из описания карты
global $tileCacheDir,$phpCLIexec;	// из файла конфигурации
if(!@$ttl) $ttl = INF;	// Вроде, $ttl здесь нигде никуда не передаётся? Ибо Inf and NaN cannot be JSON encoded

$addPath = '';
if(isset($options['layer'])) {
	if(@$options['layer'][0]=='/') $addPath = $options['layer'];
	else $addPath ='/'.$options['layer'];
	if(!@$options['getURLoptions']['layer']) $options['getURLoptions']['layer'] = $options['layer'];
};
if(isset($options['getFromSourceProc'])) {
	$getFromSourceProc = $options['getFromSourceProc'];	// 
	unset($options['getFromSourceProc']);	// в дальнейшем этот параметр не нужен, он применяется здесь
};
$fileName = "$tileCacheDir/$r$addPath/$z/$x/$y.$ext"; 	// из кэша
//echo "[getTileFromFile] fileName=$fileName; <br>\n"; 
/*
Нужно понять -- тайл сначала показывать, потом скачивать, или сначала скачивать, а потом показывать
если тайла нет -- если есть, чем скачивать - сперва скачивать, потом показывать, иначе 404
если тайл есть, он не нулевой длины, и не протух -- просто показать
если тайл есть, он не нулевой длины, и протух, и указано протухшие не показывать -- скачать, если есть, чем скачивать, потом показать, иначе 404
если тайл есть, он не нулевой длины, и протух, и не указано протухшие не показывать -- показать, потом скачать, если есть чем, иначе - просто показать
если файл есть, но нулевой длины -- использовать специальное время протухания 
*/
/* $showTHENloading
0; 	// ничего не показывать 
1; 	// сперва показывать, потом скачивать 
2; 	//сперва скачивать, потом показывать
3; 	// только показывать 
4; 	// только скачивать 

Должны ли мы получить тайл от источника синхронно?
	получить
Загрузить тайл из файловой системы
Если надо - запустить получение тайла из источника в фоне.

*/
$checkonly = @$options['checkonly'];
unset($options['checkonly']);
$needToRetrieve = @$options['needToRetrieve'];
unset($options['needToRetrieve']);
$showTHENloading = 0;	// ничего не показывать 

// Узнаем время последнего изменения тайла, а заодно - вообще наличие тайла
$now = time();
clearstatcache(true,$fileName);
$imgFileTime = @filemtime($fileName); 	// файла может не быть
//echo "tiles.php: $fileName tile exist:$imgFileTime, and expired to ".(time()-(filemtime($fileName)+$ttl))."sec. и имеет дату модификации ".date('d.m.Y H:i',$imgFileTime)."<br>\n";
if($imgFileTime) { 	// файл есть
	if($checkonly) return array('checkonly'=>filesize($fileName));
	if(($imgFileTime+$ttl) < $now) { 	// файл протух. Таким образом, файлы нулевой длины могут протухнуть раньше, но не позже.
		if($freshOnly) { 	// протухшие не показывать
			if($getURL)	{
				if($needToRetrieve) $showTHENloading = 4; 	//только скачивать (да, его нужно скачивать)
				else $showTHENloading = 2; 	//сперва скачивать, потом показывать
			}
			// else ;	// ничего не показывать
		}
		else { 	// протухшие показывать
			if($getURL) {
				if($needToRetrieve) $showTHENloading = 4; 	//только скачивать
				else $showTHENloading = 1; 	// сперва показывать, потом скачивать
			}
			else $showTHENloading = 3;	// только показывать
		};
	}
	else $showTHENloading = 3;	// файл есть и не протух - только показывать
}
else{	// файла нет
	if($checkonly) return array('checkonly'=>false);
	if($getURL) {	// файла нет, но в описании карты указано, где взять
		// Границы проверяются здесь, потому что это затратно, и делается когда уже всё.
		// А так - границы должны бы проверяться в tiles.php, до вызова getTile
		if(checkInBounds($z,$x,$y,$bounds)){	// тайл вообще должен быть?
				if($needToRetrieve) $showTHENloading = 4; 	//только скачивать
				else $showTHENloading = 2; 	//сперва скачивать, потом показывать
		};	// иначе - файла и не должно быть, ничего не показывать
	};	// иначе - файла и не должно быть, ничего не показывать
};

// возьмём тайл
$img = null;	// тайла нет
if($showTHENloading === 0) return array('img'=>$img);	//ничего не показывать 
//echo "[getTileFromFile] showTHENloading=$showTHENloading;\n";

if(!$needToRetrieve and $showTHENloading == 2){	//сперва скачивать, т.е., нужно получить тайл от источника синхронно
	$execStr = "$phpCLIexec $getFromSourceProc -z$z -x$x -y$y -r$r --options='".(json_encode($options,JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))."'";	// строку json - в кавычках обязательно!
	//echo "[getTileFromFile] execStr=$execStr;<br>\n";
	//error_log("[getTileFromFile] IRun($execStr)=".IRun($execStr).";");
	// Предотвращает множественную загрузку одного тайла одновременно, если у proxy больше одного клиента.
	// Просто подождём, пока другой экземпляр не загрузит этот тайл.
	// Авотхрен. У нас --options - в '' (json должен быть в кавычках). А в ps ax (в IRun() так) - оно будет уже без кавычек.
	// Поэтому будем проверять без --options в надежде, что одновременно с разными --options - маловероятно.
	if(IRun($execStr)) {	
		do{	// раз сперва скачивать - будем ждать, пока кто-то скачает
			sleep(1);
		}while(IRun($execStr));
	} 
	else exec($execStr,$output,$result); 	// exec будет ждать завершения. Неважно, какой там $output,$result - нас дальше интересует, что в результате произошло
	//echo "[getTileFromFile] result=$result; output:<pre>";print_r($output);echo "</pre><br>\n";
};
// Возможно, тайл получен от источника и положен в кеш
$img = @file_get_contents($fileName); 	// берём тайл из кеша
if($img === false){	// файла нет
	$img = null;	// 
}
elseif(!$img) { 	// echo "[getTileFromFile] файл нулевой длины<br>";
	$img = null;	// 
 	if($noTileReTry) $ttl= $noTileReTry; 	// если указан специальный срок протухания для файла нулевой длины -- им обозначается перманентная проблема скачивания
	if(($imgFileTime+$ttl) < $now) { 	
		// файл протух. Однако, пустым мог оказаться только что скачанный файл,
		// а $imgFileTime у нас от старого. Ну и ладно.
		// if($freshOnly) { 	// не будем также в этом случае применять требование
		// "протухшие не показывать"
		if($getURL) {
			if($needToRetrieve) $showTHENloading = 4; 	//только скачивать
			else $showTHENloading = 1; 	// сперва показывать, потом скачивать
		};
	};
};
// Концептуально, тут надо запускать фоновое скачивание тайла из источника,
// если оно требуется. Но запуск - это длительный процесс, а нам надо срочно вернуть тайл
// для показа.
// Поэтому сделаем костыль, который не был нужен до идеи, что функция getTile - пользовательская функция.
// Однако, оказалось, что это не совсем костыль - loader'у требуется узнать, есть ли уже актуальный
// тайл, или надо скачивать. Вот тут-то оно и.
switch($showTHENloading){
case 1:
case 4:
	return array('img'=>$img,'needToRetrieve'=>true);
	break;
default:
	return array('img'=>$img,'needToRetrieve'=>false);	// на всякий случай собщим, что скачивать не надо. Ага, если нет getURL - на всякий случай?
};
}; // end function getTileFromFile


function putTileToFile($mapName,$imgArray,$trueTile=array(),$options=array()){
/*
$options['layer'] = (string)$layer	put tile to path $r/$layer/
*/
global $tileCacheDir;
//echo "[putTileToFile] mapName=$mapName; options:<pre>"; print_r($options); echo "</pre><br>\n";
if(!$imgArray) return array(false,"No getted any images");
$addPath = '';
if(isset($options['layer'])) {
	if($options['layer'][0]=='/') $addPath = $options['layer'];
	else $addPath ='/'.$options['layer'];
};
// нужно только проверить совпадение полученного и правильного тайла,
// если $trueTile - массив со свойствами правильного тайла
if($trueTile){
	list($z,$x,$y,$ext,$img) = requestedTileInfo($imgArray);
	//echo "Check tile $z $x $y "; print_r($trueTile); echo "\n";
	if($z==@$trueTile[0] and $x==@$trueTile[1] and $y==@$trueTile[2]){	// в описании карты указано, какой тайл правильный
		$hash = hash('crc32b',$img);
		if($hash==$trueTile[3]){	// тайл такой, какой нужно
			return array(true,"The tile is true");	// ничего не сохраняем
		}
		else{
			return array(false,"The tile is not true, must be {$trueTile[3]}, recieved $hash");	// ничего не сохраняем
		};
	};
	return array(true,'');	// ничего не сохраняем
};

if($imgArray[0][0]===null){	// если первый тайл неправильный
	$fileName = "$tileCacheDir/$mapName$addPath/".$imgArray[0][1];
	clearstatcache(true,$fileName);
	if((@filesize($fileName))){	// однако, в хранилище есть такой файл, и он не пустой. PHP 8 must die. И вообще, идиоты -разработчики PHP шлют Warning, потому что считают всех такими же идиотами, но себя - в праве решать за всех, что правильно, а что - нет.
		return array(true,"Got null, but have any images");	// тогда не будем перезаписывать
	};
};
$umask = umask(0); 	// сменим на 0777 и запомним текущую
//file_put_contents('savedTiles',"[putTileToFile] imgArray содержит ".(count($imgArray))." элементов\n",FILE_APPEND);	
foreach($imgArray as $imgInfo){
	$fileName = "$tileCacheDir/$mapName$addPath/".$imgInfo[1];
	//@mkdir(dirname($fileName), 0755, true);
	@mkdir(dirname($fileName), 0777, true); 	// если кеш используется в другой системе, юзер будет другим и облом. Поэтому - всем всё. но реально используется umask, поэтому mkdir 777 не получится
	//chmod(dirname($fileName),0777); 	// идейно правильней, но тогда права будут только на этот каталог, а не на предыдущие, созданные по true в mkdir
	$res = file_put_contents($fileName,$imgInfo[0],LOCK_EX);
	if($res===false){
		return array(false,"ERROR save file $fileName");
	};
	@chmod($fileName,0666); 	// чтобы при запуске от другого юзера была возможность заменить тайл, когда он протухнет
	error_log("[putTileToFile] Saved ".mb_strlen($imgInfo[0],'8bit')." bytes to $fileName");	
	//file_put_contents('savedTiles',"[putTileToFile] ".mb_strlen($imgInfo[0],'8bit')." bytes to $fileName\n",FILE_APPEND);	
};
umask($umask); 	// 	Вернём. Зачем? Но umask глобальна вообще для всех юзеров веб-сервера
return array(true,'');
}; // end function putTileToFile




// Хранилище SQLite: mbtiles, oruxmaps(?)
// SQLite storage:  mbtiles, oruxmaps

function getTileFromSQLite($r,$z,$x,$y,$options=array(),$getFromSourceProc='tilefromsource.php'){
/* Получает тайл из файла $r.mbtiles, от демона, который этот файл пасёт.
Предполагается, что мы имеем дело только с хранилищем формата mbtiles, и никаких слоёв нет.

$options['checkonly']		checks is the tile exist. No tile return.
$options['needToRetrieve']	checks whether the tile needs to be  retrieve from source. May or may not return a tile.

Return:
{'img':$img, '':...}
$img = null - no tile present
This array _extract_ed to variables 
*/
global $ext,$ttl,$freshOnly,$bounds,$noTileReTry,$getURL;	// из описания карты
global $phpCLIexec;	// из файла конфигурации
if(!@$ttl) $ttl = INF;
/* $showTHENloading
0; 	// ничего не показывать 
1; 	// сперва показывать, потом скачивать 
2; 	//сперва скачивать, потом показывать
3; 	// только показывать 
4; 	// только скачивать 

Должны ли мы получить тайл от источника синхронно?
	получить
Загрузить тайл из файловой системы
Если надо - запустить получение тайла из источника в фоне.

*/
//
$checkonly = @$options['checkonly'];
unset($options['checkonly']);	// потому что options передастся в $getURL, а там эти переменные лишние
$needToRetrieve = @$options['needToRetrieve'];
unset($options['needToRetrieve']);
if(isset($options['getFromSourceProc'])) $getFromSourceProc = $options['getFromSourceProc'];	// 
$now = time();
$showTHENloading = 0;	// ничего не показывать 
$result = SQLiteWrapper($r,'getTile',array('z'=>$z,'x'=>$x,'y'=>$y));
//echo "[getTileFromSQLite] Получено от демона ".mb_strlen($result['img'],'8bit')." байт.\n";
if($result['img'] !== false) {	// тайл есть, хотя, возможно, и null. Демон говорит, что img=false, если тайла действительно нет.
	if($checkonly) return array('checkonly'=>mb_strlen($result['img'],'8bit'));
	if(isset($result['timestamp']) and (($result['timestamp']+$ttl) < $now)) { 	// файл протух.
		if($freshOnly) { 	// протухшие не показывать
			if($getURL)	{
				if($needToRetrieve) $showTHENloading = 4; 	//только скачивать
				else $showTHENloading = 2; 	//сперва скачивать, потом показывать
			};
			// else ;	// ничего не показывать
		}
		else { 	// протухшие показывать
			if($getURL) {
				if($needToRetrieve) $showTHENloading = 4; 	//только скачивать
				else $showTHENloading = 1; 	// сперва показывать, потом скачивать
			}
			else $showTHENloading = 3;	// только показывать
		};
	}
	else $showTHENloading = 3;	// файл есть и не протух - только показывать
}
else {	// тайла нет
	if($checkonly) return array('checkonly'=>false);
	if($getURL) {	// файла нет, но в описании карты указано, где взять
		// Границы проверяются здесь, потому что это затратно, и делается когда уже всё.
		// А так - границы должны бы проверяться в tiles.php, до вызова getTile
		if(checkInBounds($z,$x,$y,$bounds)){	// тайл вообще должен быть?
				if($needToRetrieve) $showTHENloading = 4; 	//только скачивать
				else $showTHENloading = 2; 	//сперва скачивать, потом показывать
		};	// иначе - файла и не должно быть, ничего не показывать
	};	// иначе - файла и не должно быть, ничего не показывать
};
//echo "[getTileFromSQLite] showTHENloading=$showTHENloading;\n";
switch($showTHENloading){
case 0:	//ничего не показывать 
	return array('img'=>null,'needToRetrieve'=>false);	// например, есть needToRetrieve, но тайла нет, и скачивать нечем
	break;
case 2:	//сперва скачивать, потом показывать
	$execStr = "$phpCLIexec $getFromSourceProc  -z$z -x$x -y$y -r$r  --options='".(json_encode($options,JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))."'";	// строку json - в кавычках обязательно!
	//echo "[getTileFromFile] execStr=$execStr;<br>\n";
	if(IRun($execStr)) sleep(1); 	// Предотвращает множественную загрузку одного тайла одновременно, если у proxy больше одного клиента. Просто подождём, пока другой экземпляр не загрузит этот тайл.
	else exec($execStr,$output,$result); 	// exec будет ждать завершения. Неважно, какой там $output,$result - нас дальше интересует, что в результате произошло
	//echo "[getTileFromFile] result=$result; output:<pre>";print_r($output);echo "</pre><br>\n";

	// Возможно, тайл получен от источника и положен в кеш
	$result = SQLiteWrapper($r,'getTile',array('z'=>$z,'x'=>$x,'y'=>$y));
case 3:	// только показывать 
	return array('img'=>$result['img'],'needToRetrieve'=>false);	// на всякий случай собщим, что скачивать не надо
	break;
case 1:	// сперва показывать, потом скачивать 
case 4:	// только скачивать 
	return array('img'=>$result['img'],'needToRetrieve'=>true);
	break;
};
};	// end function getTileFromSQLite


function putTileToSQLite($mapName,$imgArray,$trueTile=array(),$options=array()){
/* Для начала предполагается, что мы имеем дело только с хранилищем формата mbtiles 
https://github.com/mapbox/mbtiles-spec/blob/master/1.3/spec.md#vector-tileset-metadata
*/
//echo "[putTileToSQLite] mapName=$mapName; options:<pre>"; print_r($options); echo "</pre><br>\n";
if(!$imgArray) return array(false,"No getted any images");

list($z,$x,$y,$ext,$img) = requestedTileInfo($imgArray);	// номер первого тайла в $imgArray
// нужно только проверить совпадение полученного и правильного тайла,
// если $trueTile - массив со свойствами правильного тайла
if($trueTile){
	//echo "Check tile $z $x $y "; print_r($trueTile); echo "\n";
	if($z==$trueTile[0] and $x==$trueTile[1] and $y==$trueTile[2]){	// в описании карты указано, какой тайл правильный
		$hash = hash('crc32b',$img);
		if($hash==$trueTile[3]){	// тайл такой, какой нужно
			return array(true,"The tile is true");	// ничего не сохраняем
		}
		else{
			return array(false,"The tile is not true, must be {$trueTile[3]}, recieved $hash");	// ничего не сохраняем
		};
	};
	return array(true,'');	// ничего не сохраняем
};

if($img===null){	// если первый тайл неправильный
	$result = SQLiteWrapper($mapName,'getTile',array('z'=>$z,'x'=>$x,'y'=>$y));
	if($result){	// однако, в хранилище есть такой файл, и он не пустой
		return array(true,"Got null, but have any images");	// тогда не будем перезаписывать
	};
};
foreach($imgArray as $imgInfo){
	list($z,$x,$y,$ext,$img) = requestedTileInfo($imgInfo);	// оно понимает и один массив с тайлом и путём z/x/y.ext
	$result = SQLiteWrapper($mapName,'putTile',array('img'=>$img,'z'=>$z,'x'=>$x,'y'=>$y));
	if(!$result['success']) return array(false,"ERROR {$result['message']} save to $mapName database");	// если обломалось, остальные тайлы сохранять не будем
	error_log("[putTileToSQLite] Saved ".mb_strlen($img,'8bit')." bytes to $mapName database");	
};

return array(true,'');
}; // end function putTileToSQLite


function SQLiteWrapper($mapName,$request,$data=array()){
/* Выполняет $request с файлом $mapName.mbtiles, путём передачи $request демону, 
который этот файл пасёт.
При отсутствии демона -- запускает его.
Предполагается, что переменные из params.php глобальны 

Клиентское приложение к демону. Предполагается, что оно передаёт данные, потом получает,
а потом демон закрывает сокет, что служит сигналом к прекращению ожидания получения данных.
Поэтому здесь не используется socket_select и полноценный цикл общения с сокетом.

$request: getTile, putTile, getMetainfo
$data: getTile, putTile: array('z'=>$z,'x'=>$x,'y'=>$y)
*/
global $phpCLIexec;
//echo "[SQLiteWrapper] mapName=$mapName;\n";
// Просто в /tmp/ сокет делать нельзя, ибо оно индивидуально для каждого процесса из-за systemd PrivateTmp
// Если каталога нет, то он будет создан при запуске сервера, ниже.
$sockName = __DIR__."/sockets/tileproxy_".hash('crc32b',$mapName);	// hash - потому что имя карты может быть с путём
$socket = socket_create(AF_UNIX, SOCK_STREAM, 0);
$res = @socket_connect($socket,$sockName);
if(!$res){	// нет живого сокета
	// случайная задержка до ...секунды, чтобы exec для всех тайлов выполнился не одновременно,
	// и хоть какой-нибудь запустился.
	// Иначе все SQLiteTilesServer стартуют одновременно, и все считают, что они уже запущены.
	// В результате не запускается ни один.
	// В целом - вся эта лабуда гарантирует запуск демона и отдачу картинки быстрее, чем
	// таймаут браузера на получение ресурса.
	//usleep(rand(0,1000000));	// случайная задержка. Должна быть тем больше, чем медленней машина сервера.
	for($i=0;$i<10;$i++){
		exec("$phpCLIexec SQLiteTilesServer.php $mapName > /dev/null 2>&1 &"); 	// запустим демона, exec не будет ждать завершения
		for($j=0;$j<20;$j++){	// демон открывает базу данных, что процесс. Надо ждать.
			$res = @socket_connect($socket,$sockName);	// оно может подключиться к кем-то запущенному демону
			if($res) break 2;
			usleep(200000);	// а надо ли ждать, пока стартует сервер? socket_connect сколько-то ждёт и так. Надо! иначе оно реально не успевает, и открытие карты вообще ни к чему не приводит.
		};
		usleep(rand(0,1000000));	// случайная задержка.
	};
};
if(!$res) return false;
//error_log("Connected!");

$data['request']=$request;
$msg = serialize($data)."\n";
$msgLen = mb_strlen($msg,'8bit');
//echo "[SQLiteWrapper] Посылаем демону $msgLen байт<br>\n";
// Посылаем запрос, считаем, что он короткий и гарантированно отдастся за один socket_write
// Ваще не факт.
// Демон читает сокеты по socket_select, поэтому он всегда знает, когда кончились данные.
// Поэтому не надо никак сигнализировать об окончании передачи.
// Он-то всегда знает, а мы - нет. Если из сокета что-то получено за три раза - это три
// сообщения, или одно?
// Поэтому шлём признак конца сообщения: \n
do{
	//echo "Посылаем\n";
	$res = socket_write($socket, $msg, $msgLen);	
	//$res = socket_send($socket, $msg, $msgLen,MSG_EOR);
	//echo "Послали $res байт\n";
	if($res===false) {
		//echo "Облом отдачи данных\n";
		@socket_close($socket); 	// он может быть уже закрыт
		return false;
	}
	elseif($res < $msgLen){	// клиент не принял всё. У него проблемы?
		error_log("Not all data was writed to socket $n by: " . socket_strerror(socket_last_error($sock)));
		$msgLen-=$res;
		continue;	//
	};
	break;
}while(true);	// нужно ли вот это - остаётся открытым. Потребность не наблюдалась.

// По причине нехватки буферов и неудачного расположения светил данные могут поступать в сокет
// неполностью. Поэтому нужно читать, пока не кончится.
// Однако, поскольку мы читаем в режиме PHP_BINARY_READ, мы не знаем, когда данные кончились:
// даже если прочли уже всё, никакого сигнала об окончании данных не поступает.
// Даже если указать большой буфер, и считать, что если приняли меньше буфера - то приняли всё,
// данные могут поступать маленькими кусками, меньше буфера.
// Поэтому сигналом о том, что данные кончились является закрытие сокета сервером.
$result = null; $bufSize = 1048576;
do{
	//error_log("[SQLiteWrapper] Wait from server");
	// socket_read штатно не прекращает чтение никаким способом, посылай ему /n или нет
	// Поэтому прекращение ожидания прихода данных можно сделать либо закрытием сокета
	// отсылающей стороной, либо использованием режима socket_set_nonblock($socket); и чтением
	// и контролем данных руками в цикле.
	// Из этого должно следовать, что в штатном режиме socket_read прочтёт всё за один раз, и цикл
	// не нужен, но нет - в PHP_NORMAL_READ оно читает кусками, иногда мелкими, хотя отправляющая
	// сторона говорит, что отправила всё за один раз.
	// В режиме PHP_BINARY_READ оно читает за один раз, если прекращение чтения сделано закрытием
	// сокета.
	//echo "Ждём от демона\n";
	$buf = socket_read($socket, $bufSize, PHP_BINARY_READ);
	//$buf = socket_read($socket, $bufSize, PHP_NORMAL_READ);	// обязательно требует, чтобы строка кончалась на \n, иначе не принимает всё
	//echo "[SQLiteWrapper] Получили от демона: ".(mb_strlen($buf,'8bit'))." байт<br>\n"; "|$result|\n";
	if($buf!==false){
		$result .= $buf;
		//if(mb_strlen($buf,'8bit')<=$bufSize) break;	// прочли всё - не обязательно, данные могли идти маленькими кусками
	};
}while($buf);
@socket_close($socket); 	// он может быть уже закрыт

$result = unserialize($result);	// null оно молча приведёт в false, хотя в доке ...
if($result===false){
	$result = array("img"=>false,"humanName"=>array("en"=>"Some ERROR in database \"$mapName\" It's impossible to use it!"));
};
//error_log("[SQLiteWrapper] Request: r=$r, z=$z, x=$x, y=$y; Respoce: ".(mb_strlen($result['img'],'8bit'))." bytes of {$result['ext']}");
//echo "[SQLiteWrapper] Требовали $mapName; Декодировали img: ".(mb_strlen($result['img'],'8bit'))." байт<br>\n"; echo "<br><pre>\n"; var_dump($result); echo "</pre>\n";
return $result;
};



// Функции обработки картинки для сохранения
// Common image prepare function for save to storage

function splitToTiles($originalImg,$z,$x,$y,$ext='png'){
/* Режет картинку на тайлы по 256 пикселов в разграфке ZXY.
Возвращает массив картинок и путей вида [[tile,"$z/$x/$y.$ext"]].
Предполагается, что $z,$x,$y - это верхний левый (первый) тайл.
Если формат входного файла экзотический, то будет возвращён png.
Cuts the image into 256 pixel tiles.
Returns an array of images and paths like [[tile,"$z/$x/$y.$ext"]].
It is assumed that $z,$x,$y are the upper-left (first) tile.
If the input file format is exotic, png will be returned.
0 3 6
1 4 7
2 5 8
*/
$imgs = array();
$imgSize = getimagesizefromstring($originalImg);
//print_r($imgSize);
$cols = intdiv($imgSize[0],256);	// ширина
$rows = intdiv($imgSize[1],256);	// высота
//echo "По горизонтали:$cols, по вертикали:$rows;\n";

$gd_img = imagecreatefromstring($originalImg);	// создаём полноцветную картинку 
for($c=0; $c<$cols; $c++){
	// imagecrop и imagecopy не сохраняют прозрачность,
	// поэтому порезка картинки делается с помощью imagecopy в картинку,
	// предварительно покрашеную в прозрачность.
	// Видимо, прозрачные пиксели вообще не переносятся, т.е. в целевой картинке красятся первым цветом.
	// А первый цвет мы сделали прозрачным.
	$imgC   = imagecreatetruecolor(256, $imgSize[1]);
	$transparentColor = imagecolorallocatealpha($imgC, 0, 0, 0, 127);
	imagefill($imgC, 0, 0, $transparentColor);
	imagesavealpha($imgC,true);
	imagecopy($imgC,$gd_img, 0, 0, $c*256, 0, 256, $imgSize[1]);	// копируем нашу картинку в созданную.
	//imagepng($imgC,"./$/img/imgC$c.png");
	for($r=0; $r<$rows; $r++){
		$img   = imagecreatetruecolor(256, 256);
		$transparentColor = imagecolorallocatealpha($img, 0, 0, 0, 127);
		imagefill($img, 0, 0, $transparentColor);
		imagesavealpha($img,true);
		imagecopy($img, $imgC, 0, 0, 0, $r*256, 256, 256);	// копируем нашу картинку в созданную.
		//imagepng($img,"./$/img/img$r.png");

		// А тепрь из gd image сделаем обратно нормальную картику
		ob_start();	// оно может быть вложенным
		ob_clean();
		switch($imgSize[2]){	// IMAGETYPE_XXX constant
		case IMG_BMP:
			imagebmp($img);
			break;
		case IMG_GIF:
			imagegif($img);
			break;
		case IMG_JPG:
			imagejpeg($img);
			break;
		case IMG_PNG:
			imagepng($img);
			break;
		case IMG_WBMP:
			image2wbmp($img);
			break;
		case IMG_WEBP:
			imagewebp($img);
			break;
		default:
			imagepng($img);
			$ext = 'png';
		};
		imagedestroy($img);
		$img = ob_get_contents();
		ob_end_clean();
		$imgs[] = array($img,"$z/".($x+$c)."/".($y+$r).".$ext");
	};
	imagedestroy($imgC);
};
imagedestroy($gd_img);
return $imgs;
}; // end function splitToTiles


function requestedTileInfo($imgArray){
/* Получает массив [$img,"$z/$x/$y.$ext"] или массив таких массивов.
возвращает массив [$z,$x,$y,$ext,$img] из этого массива или из первого элемента массива массивов.
Считается, что первый элемент - запрошенный тайл.
*/
//echo "[requestedTileInfo] imgArray: "; print_r($imgArray); echo "\n";
if(is_array($imgArray[0])) $imgInfo = $imgArray[0];
else $imgInfo = $imgArray;
//echo "[requestedTileInfo] imgInfo: "; print_r($imgInfo); echo "\n";
list($z,$x,$y) = explode('/',$imgInfo[1]);
$y = explode('.',$y);
$ext = $y[1];
$y = $y[0];
//echo "[requestedTileInfo] {$imgInfo[1]} z=$z; x=$x; y=$y; ext=$ext;\n";
$img = $imgInfo[0];
return array($z,$x,$y,$ext,$img);
}; // end function requestedTileInfo


function requestedTileFirst($z,$x,$y,$ext,$imgArray){
$requestedTileInfo = "$z/$x/$y.$ext";
//echo "[requestedTileFirst] Ищем $requestedTileInfo\n";
foreach($imgArray as $key=>$imgInfo){
	if($requestedTileInfo == $imgInfo[1]){
		//echo "[requestedTileFirst] key=$key; imgInfo[1]={$imgInfo[1]};\n";
		unset($imgArray[$key]);
		array_unshift($imgArray,$imgInfo);
		break;
	};
};
return $imgArray;
};	// end function requestedTileFirst


function createJob($mapSourcesName,$z,$x,$y,$oneOnly=FALSE) {
/* Создаёт задание для загрузчика
для скачивания карты с именем $mapSourcesName
начиная с тайла $z,$x,$y
или если $oneOnly -- только этот тайл
*/
global $jobsDir,$jobsInWorkDir,$phpCLIexec; 	// из params.php и параметров карты
$jobName = "$mapSourcesName.$z"; 	// имя файла задания
$umask = umask(0); 	// сменим на 0777 и запомним текущую
//error_log("tiles.php createJob: Update loader job $jobsInWorkDir/$jobName by $x,$y");
if($oneOnly) { 	// нужно загрузить только один тайл
	// нужно положить задание в каталог заданий для загрузчика, есть там такое, или нет
	file_put_contents("$jobsInWorkDir/$jobName", "$x,$y\n",FILE_APPEND); 	// создадим/добавим файл задания для загрузчика
	@chmod("$jobsDir/$jobName",0666); 	// чтобы запуск от другого юзера
}
else { 	// нужно загрузить всё
	// нужно добавить к заданию для загрузчика, если там такое есть
	// ибо если просто дать его планировщику, то оно исчезнет
	if(file_exists("$jobsInWorkDir/$jobName")){
		file_put_contents("$jobsInWorkDir/$jobName", "$x,$y\n",FILE_APPEND); 	// создадим/добавим файл задания для загрузчика
		@chmod("$jobsDir/$jobName",0666); 	// чтобы запуск от другого юзера
	};
	// дадим задание планировщику
	file_put_contents("$jobsDir/$jobName", "$x,$y\n",FILE_APPEND); 	// создадим/добавим файл задания для планировщика. Понимаем, что этот тайл не будет скачан, если задание существует и скачивается. Будут скачаны только тайлы следующего масштаба. Но выше мы положили то же самое в задание для загрузчика.
	@chmod("$jobsDir/$jobName",0666); 	// чтобы запуск от другого юзера
};
umask($umask); 	// 	Вернём. Зачем? Но umask глобальна вообще для всех юзеров веб-сервера
if(!IRun('loaderSched')){ 	// если не запущено ни одного планировщика
	error_log("tiles.php createJob: Need scheduler for zoom $z; phpCLIexec=$phpCLIexec;");
	//echo "tiles.php createJob: Need scheduler for zoom $z; phpCLIexec=$phpCLIexec;<br>\n";
	//exec("$phpCLIexec loaderSched.php > /dev/null 2>&1 &",$output,$result); 	// асинхронно.
	exec("$phpCLIexec loaderSched.php > /dev/null &",$output,$result); 	// асинхронно. Так будет виден вывод loaderSched
	//echo "[createJob] result=$result; output:<pre>";print_r($output);echo "</pre><br>\n";
};
}; // end function createJob

?>

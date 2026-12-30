<?php
/* функции, используемые более чем в одном скрипте
quickFilePutContents - запись файла в tmp, а затем переименование

setColorsTransparent - Делает прозрачными указанные цвета в данном тайле.
addTransparent($img,$opacity=67) - делает полупрозрачными все цвета
changeColorsTo($img,$colorsFrom,$colorTo)	Заменяет цвета на указанный

randomUserAgent($userAgents=null) - возвращает случайную строку с информацией о браузере для http заголовка User-Agent
changeTORnode($mapname,$tilesPerNode=10)	Предпринимается попытка смены выходной ноды TOR, если для mapname уже получено $tilesPerNode тайлов
*/

function quickFilePutContents($fileName,$content) {
/**/
$tmpFileName = tempnam('','');
//echo "$tmpFileName \n";
file_put_contents($tmpFileName,$content);
rename($tmpFileName,$fileName);
}

function setColorsTransparent($img,$colors,$dColor=5,$strct=true){
/*
Делает прозрачными указанные цвета в данном тайле. Возвращает png вне зависимости от 
формата исходной картинки, если преобразование произошло.
Иначе - возвращает исходную картинку.
Если возвращает png, то соответственно меняет глобальные $ext и $ContentType.
$dColor - +- погрешность указанных цветов по каждому основному цвету

Requirements: php-gd

$colors массив цветов, которые надо сделать прозрачным; цвет - это массив int чисел [r,g,b]

Подход с поиском цветов. Примерно в 10 раз быстрее наивного подхода - с перебором пикселей.
Однако делает из полноцветной картинки палитровую.
Нельзя в полноцветной картинке иметь прозрачными два цвета, и нельзя изменить прозрачный цвет.
Поэтому imagecolortransparent ваще не работает, если на картинке уже есть прозрачный цвет.
Т.е., нужно хитро заменить прозрачный цвет своим, потом этим же цветом - те, которые
должны быть прозрачными, а потом сделать этот свой цвет прозрачным.
К сожалению, это невозможно. Цвета, одинаковые по цвету, будут всё равно разными цветами,
и сделать прозрачным можно только один из них. А заменить именно один цвет другим нельзя.
Кроме того, перекрасить цвет в true color изображении невозможно: imagecolorset завершается ошибкой
imagecolorset работает только для индексированных изображений.

Зато в индексированном изображении сколько угодно цветов могут быть прозрачными.

*/
global $ext,$ContentType;
$gd_img = imagecreatefromstring($img);	// создаём полноцветную картинку 
if(!$gd_img) return $img;	// картинку не удалось распознать: левый формат, вообще нет, etc.
if($dColor == null) $dColor = 5;
$colorsPresent = array();
$transparentColorS = array();

//echo "[setColorsTransparent] dColor=$dColor; strct=$strct; colors:"; print_r($colors); echo "\n";

// Выясним, есть ли точно требуемые цвета в исходной полноцветной картинке
foreach($colors as $color){
	list($r,$g,$b) = $color;
	//echo "[setColorsTransparent] $r,$g,$b ".gettype($gd_img)."\n";
	if($strct) $transparentColor = imagecolorexact($gd_img,$r,$g,$b);
	else $transparentColor = imagecolorclosest($gd_img,$r,$g,$b);	// вообще говоря - это дело хрен его знает, что найдёт
	//echo "[setColorsTransparent] transparentColor=$transparentColor;\n";
	if($transparentColor != -1) $colorsPresent[] = $color;	// цвет есть в тайле
};

if(!count($colorsPresent)) return $img;	// нужных цветов нет в исходном полноцветном изображении

// нужные цвета есть в исходном полноцветном изображении
// результат будет png, вне зависимости от формата исходного изображения, поэтому
// поменяем глобальные сведения о формате картинки
$ext = 'png'; 	
$ContentType = "image/$ext";

$backgroundImg = imagecreatetruecolor(255, 255);	// создаём полноцветную картинку

// Однако, в изображении уже может быть прозрачный цвет, определить наличие которого невозможно?
$linerColor = array(238, 238, 238);	// цвет для подмены существующего прозрачного. Удобный или незаметный.
$colorsPresent[] = $linerColor;	// добавим цвет подкладки в список имеющихся
// Сделаем замену прозрачного цвета на известный, на цвет подкладки.
list($r,$g,$b) = $linerColor;
$color = imagecolorallocate($backgroundImg,$r,$g,$b);	// регистрируем цвет
imagefill($backgroundImg, 0, 0, $color);	// закрашиваем картинку этим цветом
// копируем нашу картинку в созданную. Тут магия: после преобразования полноцветной
// картинки в палитровую прозрачный цвет закрасится цветом фона (но не точно этим!!!!)
imagecopy($backgroundImg, $gd_img, 0, 0, 0, 0, 255, 255);	
$gd_img = $backgroundImg;

// Сделаем наше изображение из полноцветного в изображение 
// в индексированных цветах (не может быть больще 256 цветов)
// потому что imagecolorset можно только в палитровой картинке.
imagetruecolortopalette($gd_img,false,256);	
// Беда в том, что там получилось море цветов, похожих на $linerColor, несмотря на false в imagetruecolortopalette.
// Кроме того, картинка могла быть исходно не в чистых цветах, и там по жизни есть много похожих.
// В результате что пиксели указанного или цвета $linerColor есть, но их мало. А основное количество - пиксели
// более далёкого, хотя и весьма похожего цвета. Поэтому визуально - замена цвета "не работает".
// Оно работает, только этого не видно.
// Можно искать не точно этот цвет (imagecolorexact), а ближайший (imagecolorresolve), но можно 
// получить только один ближайший. А поскольку надо все, то перебор цветов и получение
// точно указанного. Тем более, что imagecolorexact сильно быстрее imagecolorresolve.
// Поэтому для компенсации косяков imagetruecolortopalette и для преодоления того, что картинка
// может быть не в чистых цветах, будем искать не только указанные цвета и цвет подкладки,
// а эти цвета и цвета +- указанное отклонение.
foreach($colorsPresent as $color){
	list($r,$g,$b) = $color;
	for($rr=$r-$dColor;$rr<=$r+$dColor;$rr++){
		for($gg=$g-$dColor;$gg<=$g+$dColor;$gg++){
			for($bb=$b-$dColor;$bb<=$b+$dColor;$bb++){
				if(($rr<0)or($gg<0)or($bb<0)or($rr>255)or($gg>255)or($bb>255)){
					continue;
				};
				$transparentColorS[] = imagecolorexact($gd_img,$rr,$gg,$bb);
			};
		};
	};
};
$transparentColorS = array_unique($transparentColorS);
rsort($transparentColorS);
array_pop($transparentColorS);
//print_r($transparentColorS); echo "\n";
// Теперь просто заменим найденные цвета на прозначные
foreach($transparentColorS as $transparentColor){
	$res = imagecolorset($gd_img,$transparentColor,0,0,0,127);
};
// А тепрь из gd image сделаем обратно нормальную картику
ob_start();	// оно может быть вложенным
ob_clean();
imagepng($gd_img);
imagedestroy($gd_img);
$img = ob_get_contents();
ob_end_clean();
return $img;
}; // end function setColorsTransparent


function addTransparent($img,$opacity=67){
/* 
Добавляет прозрачность к изображению, одновременно делая его из полноцветного в палитровое.
Adding opacity to $img and convert it to pallete img.
$opacity = 0 ... 127
*/
global $ext,$ContentType;
// результат будет png, вне зависимости от формата исходного изображения, поэтому
// поменяем глобальные сведения о формате картинки
$ext = 'png'; 	
$ContentType = "image/$ext";

$gd_img = imagecreatefromstring($img);	// создаём полноцветную картинку 

$backgroundImg = imagecreatetruecolor(255, 255);	// создаём полноцветную картинку
$linerColor = array(238, 238, 238);	// цвет для подмены существующего прозрачного. Удобный или незаметный.
list($r,$g,$b) = $linerColor;
$color = imagecolorallocate($backgroundImg,$r,$g,$b);	// регистрируем цвет
imagefill($backgroundImg, 0, 0, $color);	// закрашиваем картинку этим цветом
imagecopy($backgroundImg, $gd_img, 0, 0, 0, 0, 255, 255);	// копируем нашу картинку в созданную.
$gd_img = $backgroundImg;

// сделаем наше изображение из полноцветного в изображение 
// в индексированных цветах (не может быть больще 256 цветов)
imagetruecolortopalette($gd_img,false,255);	
// После преобразования в палитровое изображение $linerColor изменился и/или размножился.
// Ну такая кривая imagetruecolortopalette
// Поэтому найдём его и близкие цвета.
$transparentColorS = array();
$dColor = 5;
list($r,$g,$b) = $linerColor;
for($rr=$r-$dColor;$rr<=$r+$dColor;$rr++){
	for($gg=$g-$dColor;$gg<=$g+$dColor;$gg++){
		for($bb=$b-$dColor;$bb<=$b+$dColor;$bb++){
			if(($rr<0)or($gg<0)or($bb<0)or($rr>255)or($gg>255)or($bb>255)){
				continue;
			};
			$transparentColorS[] = imagecolorexact($gd_img,$rr,$gg,$bb);
		};
	};
};
$transparentColorS = array_unique($transparentColorS);
rsort($transparentColorS);
array_pop($transparentColorS);
// Теперь заменим найденные цвета на прозначные
foreach($transparentColorS as $transparentColor){
	//echo "Цвет № $transparentColor "; print_r(imagecolorsforindex($gd_img,$transparentColor)); echo "\n";
	$res = imagecolorset($gd_img,$transparentColor,0,0,0,127);
	if($res!==null) echo "gd_img Перекраска цвета $transparentColor обломалась\n";
};

// А теперь каждый цвет, кроме более прозрачных, заменяем на такой же, но с указанной прозрачностью
for($i=0;$i<imagecolorstotal($gd_img);$i++){
	list('red'=>$r,'green'=>$g,'blue'=>$b,'alpha'=>$alpha) = imagecolorsforindex($gd_img,$i);
	if($alpha < $opacity) {
		//echo "$r,$g,$b,$alpha\n";
		imagecolorset($gd_img,$i,$r,$g,$b,$opacity);
	}
};

// Теперь из gd image сделаем обратно нормальную картику
ob_start();	// оно может быть вложенным
ob_clean();
imagepng($gd_img);
imagedestroy($gd_img);
$img = ob_get_contents();
ob_end_clean();
return $img;
}; // end function addTransparent


function changeColorsTo($img,$colorsFrom,$colorTo){
/* Заменяет цвета на указанный

НЕ ГОДИТСЯ для картинок с прозрачностью!!!!
Если в картинке есть прозрачность - она исчезнет.

Ещё делает картинку из полноцветной в индексированную, что портит её цвета.

$colorsFrom массив цветов, которые надо сделать прозрачным; цвет - это массив int чисел [r,g,b]
*/
global $ext,$ContentType;
$gd_img = imagecreatefromstring($img);	// создаём полноцветную картинку 
$colorsPresent = array();
$indexColorsPresent = array();
// 
list($rTO,$gTO,$bTO) = $colorTo;
//echo "colorTo: $rTO,$gTO,$bTO\n";

// Выясним, есть ли точно требуемые цвета в исходной полноцветной картинке
foreach($colorsFrom as $color){
	list($r,$g,$b) = $color;
	$ind = imagecolorexact($gd_img,$r,$g,$b);
	//echo "ind=$ind;\n";
	if($ind != -1) $colorsPresent[] = $color;	// цвет есть в тайле
};
if(!count($colorsPresent)) return $img;	// нужных цветов нет в исходном полноцветном изображении

// сделаем наше изображение из полноцветного в изображение 
// в индексированных цветах (не может быть больще 256 цветов)
imagetruecolortopalette($gd_img,false,255);	

// В результате этого деяния все цвета изменились.
// Поэтому будем искать похожие с точностью dColor
$dColor = 5;
foreach($colorsPresent as $color){
	list($r,$g,$b) = $color;
	for($rr=$r-$dColor;$rr<=$r+$dColor;$rr++){
		for($gg=$g-$dColor;$gg<=$g+$dColor;$gg++){
			for($bb=$b-$dColor;$bb<=$b+$dColor;$bb++){
				if(($rr<0)or($gg<0)or($bb<0)or($rr>255)or($gg>255)or($bb>255)){
					continue;
				};
				$indexColorsPresent[] = imagecolorexact($gd_img,$rr,$gg,$bb);
			};
		};
	};
};
$indexColorsPresent = array_unique($indexColorsPresent);
rsort($indexColorsPresent);
array_pop($indexColorsPresent);	// убираем -1
print_r($indexColorsPresent); echo "\n";

// Теперь просто заменим найденные цвета на указанный
foreach($indexColorsPresent as $ind){
	$res = imagecolorset($gd_img,$ind,$rTO,$gTO,$bTO,0);
	//if($res === null) echo "Цвет заменён\n";
	//elseif($res === false) echo "Цвет не заменён\n";
	//else echo "Чё это было?\n";
};

// результат будет png, вне зависимости от формата исходного изображения, поэтому
// поменяем глобальные сведения о формате картинки
$ext = 'png'; 	
$ContentType = "image/$ext";

// А тепрь из gd image сделаем обратно нормальную картику
ob_start();	// оно может быть вложенным
ob_clean();
imagepng($gd_img);
imagedestroy($gd_img);
$img = ob_get_contents();
ob_end_clean();
return $img;
}; // end function changeColorsTo


function randomUserAgent($userAgents=null){
if(!$userAgents){
	$userAgents = [
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:107.0) Gecko/20100101 Firefox/107.0",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:108.0) Gecko/20100101 Firefox/108.0",
	"Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/107.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/107.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.1 Safari/605.1.15",
	"Mozilla/5.0 (X11; Linux x86_64; rv:107.0) Gecko/20100101 Firefox/107.0",
	"Mozilla/5.0 (X11; Linux x86_64; rv:108.0) Gecko/20100101 Firefox/108.0",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:107.0) Gecko/20100101 Firefox/107.0",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36 Edg/108.0.1462.54",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:108.0) Gecko/20100101 Firefox/108.0",
	"Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:108.0) Gecko/20100101 Firefox/108.0",
	"Mozilla/5.0 (Windows NT 10.0; rv:108.0) Gecko/20100101 Firefox/108.0",
	"Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/107.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36 Edg/108.0.1462.46",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.2 Safari/605.1.15",
	"Mozilla/5.0 (X11; Linux x86_64; rv:102.0) Gecko/20100101 Firefox/102.0",
	"Mozilla/5.0 (Windows NT 10.0; rv:107.0) Gecko/20100101 Firefox/107.0",
	"Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:107.0) Gecko/20100101 Firefox/107.0",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/99.0.4844.51 Safari/537.36",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/107.0.0.0 Safari/537.36 Edg/107.0.1418.62",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/107.0.0.0 Safari/537.36 OPR/93.0.0.0",
	"Mozilla/5.0 (Windows NT 6.1; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:102.0) Gecko/20100101 Firefox/102.0",
	"Mozilla/5.0 (Windows NT 10.0; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.6.1 Safari/605.1.15",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:106.0) Gecko/20100101 Firefox/106.0",
	"Mozilla/5.0 (Windows NT 6.3; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36",
	"Mozilla/5.0 (X11; Linux x86_64; rv:106.0) Gecko/20100101 Firefox/106.0",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.0 Safari/605.1.15",
	"Mozilla/5.0 (X11; Linux x86_64; rv:103.0) Gecko/20100101 Firefox/103.0",
	"Mozilla/5.0 (Windows NT 10.0; rv:102.0) Gecko/20100101 Firefox/102.0",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/106.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/105.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36 Edg/108.0.1462.42",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/103.0.0.0 Safari/537.36",
	"Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/106.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/106.0.0.0 Safari/537.36",
	"Mozilla/5.0 (X11; Linux x86_64; rv:107.0) Gecko/20100101 Edge/107.0.1418.62",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/105.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36 OPR/94.0.0.0",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:109.0) Gecko/20100101 Firefox/109.0",
	"Mozilla/5.0 (Windows NT 6.1; Win64; x64; rv:108.0) Gecko/20100101 Firefox/108.0",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:102.0) Gecko/20100101 Firefox/102.0",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_2) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/79.0.3945.88 Safari/537.36",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_6) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36",
	"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.6 Safari/605.1.15",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/106.0.0.0 Safari/537.36 OPR/92.0.0.0",
	"Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:105.0) Gecko/20100101 Firefox/105.0"
	];
};
return $userAgents[array_rand($userAgents)];
}; // end function randomUserAgent


function changeTORnode($mapname,$tilesPerNode=10){
/* Предпринимается попытка смены выходной ноды TOR, если для mapname уже получено 
$tilesPerNode тайлов 
Use it if you hawe Tor as proxy, and want change exit node every $tilesPerNode try. https://stackoverflow.com/questions/1969958/how-to-change-the-tor-exit-node-programmatically-to-get-a-new-ip
tor MUST have in torrc: ControlPort 9051 without authentication: CookieAuthentication 0 and #HashedControlPassword
Alternative: set own port, config tor password by tor --hash-password my_password and stay password in `echo authenticate '\"\"'`
*/
global $opts;
if(!@$opts['http']['proxy']) return;
if(!$mapname) $mapname = 'changeTORnode';

$getTorNewNode = "(echo authenticate '\"\"'; echo signal newnym; echo quit) | nc localhost 9051"; 	

//$dirName = sys_get_temp_dir()."/tileproxyCacheInfo"; 	// права собственно на /tmp в системе могут быть замысловатыми
$dirName = "tmp/tileproxyCacheInfo/";
$umask = umask(0); 	// сменим на 0777 и запомним текущую
@mkdir($dirName, 0777, true);
$tilesCntFile = "$dirName/tilesCnt_$mapname";
$tilesCnt = @file_get_contents($tilesCntFile);

//$context = stream_context_create($opts);
//error_log("скачано через ".file_get_contents('https://check.torproject.org/api/ip',false,$context)." : $tilesCnt\n");
if ($tilesCnt > $tilesPerNode) { 	// если уже пора
	//echo"getting new Tor exit node\n";
	exec($getTorNewNode);	// сменим выходную ноду Tor
	//error_log("getting new Tor exit node. New node ".file_get_contents('https://check.torproject.org/api/ip',false,$context)."\n");
	$tilesCnt = 1;
}
else $tilesCnt++;
file_put_contents($tilesCntFile,$tilesCnt);
@chmod($tilesCntFile,0666); 	// всем всё, чтобы работало от любого юзера. Но изменить права существующего файла, созданного другим юзером не удастся.
umask($umask); 	// 	Вернём. Зачем? Но umask глобальна вообще для всех юзеров веб-сервера
}; // end function changeTORnode
?>

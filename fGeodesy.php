<?php
/*
pixResolution - Размер пикселя указанного масштаба на указанной долготе в метрах 	 tileproxy/fcommon.php
tileNum2degree - Tile numbers to lon./lat. left top corner	 tileproxy/fcommon.php
tileNum2mercOrd - Tile numbers to linear coordinates left top corner on mercator ellipsoidal	 tileproxy/fcommon.php
tileNum2ord - Tile numbers to linear coordinates left top corner on mercator spherical
merc_x - Долготу в линейную координату x, Меркатор на эллипсоиде	tileproxy/fcommon.php
merc_y - Широту в линейную координату y, Меркатор на эллипсоиде	tileproxy/fcommon.php
lon2x - Долготу в линейную координату x, Меркатор на сфере
lat2y - Широту в линейную координату x, Меркатор на сфере
x2lon - Линейную координату x в долготу, Меркатор на сфере
y2lat - Линейную координату y в широту, Меркатор на сфере
coord2tileNum - координаты в номер тайла	 tileproxy/fcommon.php
tileNum2tileNum($zFrom,$xFrom,$yFrom,$zTo):array Для тайла From возвращает массив тайлов To масштаба $zTo, которые покрывают тайл From
nextZoom - Возвращает четыре номера тайлов следующего (большего) масштаба
bearing($pair) $pair = array(array($lon,$lat),array($lon,$lat)) Азимут между точками	map/dashboard.php
equirectangularDistance($from,$to)
destinationPoint($from,$distance,$bearing)
checkInBounds - находится ли указанный тайл в пределах указанных границ
normalizeLongitudeDelta($lon1,$lon2) Нормализует разницу долгот для корректного прохождения через антимеридиан.

checkAxisClip Вспомогательная функция для алгоритма Лианга-Барски
tilesByStretch($stretch,$z,$tileSize = 256) Возвращает номера всех тайлов, через которые проходит отрезок, с учетом пересечения антимеридана.

tileBorderIntersection($stretch,$tile,$zoom) Возвращает точку пересечения границы тайла отрезком

geoToGlobalPixels($point, $zoom,$tileSize=256) Преобразует геокоординаты в глобальные пиксели заданного зума.
globalPixelsToGeo($point,$zoom,$tileSize=256) Преобразует пиксельные координаты глобального пространства обратно в lat/lon.
globalPixelsTOtileNum($globalPixelPoint,$tileSize=256) Преобразует точку в координатах глобальных пикселей в номер тайла того масштаба, в котором координаты, и координаты GD пикселя внутри тайла.
globalPixelsTOtileLocal($pointPIX,$tile,$tileSize=256) возвращает локальные координаты внутри указанного тайла точки, указанной глобальными пиксельными координатами 

getLinePixels($from,$to) Растеризует прямую по прямоугольной сетке перемещеним по X и Y, гарантирует заполнение всех пикселей

rasterizeEarthLineInZoom($fromGeo,$toGeo,$zoom,$tileSize=256) Растеризация линии, выраженной географическими координатами, по сетке пикселей указанного масштаба.


*/

function pixResolution($lat_deg,$zoom,$tile_size=256,$equator=40075016.686){
/* Размер пикселя указанного масштаба на указанной долготе в метрах
$equator - длина экватора в метрах, по умолчанию -- WGS-84
https://wiki.openstreetmap.org/wiki/Slippy_map_tilenames#Resolution_and_Scale
*/
$z0rez = $equator / $tile_size; 	// разрешение тайла масштаба 0 на экваторе
return $z0rez * cos(deg2rad($lat_deg)) / pow(2, $zoom);
} // end function pixResolution

function tileNum2degree($zoom,$xtile,$ytile) {
/* Tile numbers to lon./lat. left top corner
// http://wiki.openstreetmap.org/wiki/Slippy_map_tilenames
*/
$n = pow(2, $zoom);
$lon_deg = $xtile / $n * 360.0 - 180.0;
$lat_deg = rad2deg(atan(sinh(pi() * (1 - 2 * $ytile / $n))));
return array('lon'=>$lon_deg,'lat'=>$lat_deg);
}

function tileNum2mercOrd($zoom,$xtile,$ytile,$r_major=6378137.000,$r_minor=6356752.3142) {
/* Меркатор на эллипсоиде
Tile numbers to linear coordinates left top corner on mercator ellipsoidal
*/
$deg = tileNum2degree($zoom,$xtile,$ytile);
$lon_deg = $deg['lon'];
$lat_deg = $deg['lat'];
//return array('x'=>round(merc_x($lon_deg),10),'y'=>round(merc_y($lat_deg),10));
return array('x'=>merc_x($lon_deg,$r_major),'y'=>merc_y($lat_deg,$r_major,$r_minor));
}

function tileNum2ord($zoom,$xtile,$ytile) {
/* Меркатор на сфере
Tile numbers to linear coordinates left top corner on mercator spherical
*/
$deg = tileNum2degree($zoom,$xtile,$ytile);
$lon_deg = $deg['lon'];
$lat_deg = $deg['lat'];
return array('x'=>lon2x($lon_deg),'y'=>lat2y($lat_deg));
};

function merc_x($lon,$r_major=6378137.000) {
/* Меркатор на эллипсоиде
Долготу в линейную координату x
// http://wiki.openstreetmap.org/wiki/Mercator#PHP_implementation
*/
return $r_major * deg2rad($lon);
}

function merc_y($lat,$r_major=6378137.000,$r_minor=6356752.3142) {
/* Меркатор на эллипсоиде
Широту в линейную координату y
// http://wiki.openstreetmap.org/wiki/Mercator#PHP_implementation
*/
	if ($lat > 89.5) $lat = 89.5;
	if ($lat < -89.5) $lat = -89.5;
    $temp = $r_minor / $r_major;
	$es = 1.0 - ($temp * $temp);
    $eccent = sqrt($es);
    $phi = deg2rad($lat);
    $sinphi = sin($phi);
    $con = $eccent * $sinphi;
    $com = 0.5 * $eccent;
	$con = pow((1.0-$con)/(1.0+$con), $com);
	$ts = tan(0.5 * ((M_PI*0.5) - $phi))/$con;
    $y = - $r_major * log($ts);
    return $y;
}

/* Меркатор на сфере EPSG:3857, Web Mercator
https://wiki.openstreetmap.org/wiki/Mercator#PHP
*/
function lon2x($lon){
// Долготу в линейную координату x
	return deg2rad($lon) * 6378137.0;
}
function lat2y($lat){
// Широту в линейную координату x
	return log(tan(M_PI_4 + deg2rad($lat) / 2.0)) * 6378137.0; 
}
function x2lon($x){
// Линейную координату x в долготу
	return rad2deg($x / 6378137.0); 
}
function y2lat($y){
// Линейную координату y в широту
	return rad2deg(2.0 * atan(exp($y / 6378137.0)) - M_PI_2);
}

function coord2tileNum($point,$zoom,$real=false){
/* координаты в градусах в номер тайла, внутри которого лежат эти координаты
Используется проекция Web Mercator.
$point['lon'=>0,'lat'=>0]
$real возвращает номер тайла в виде действительного числа, что необходимо для алгоритма Лианга-Барски
используемого для определения тайлов, пересекаемых отрезком.
Дробная часть показывает, внутри какого именно места отрезок входит в тайл и выходит из него.
*/
// Приведение широты
$maxLat = 85.0511287798;	// WGS84 не существует близ полюсов
if ($point['lat'] > $maxLat) $point['lat'] = $maxLat;
if ($point['lat'] < -$maxLat) $point['lat'] = -$maxLat;
// Приведение долготы к +- 180	Это не надо, потому что координаты, пересекающие антимередиан, приводятся к > 180
//while ($point['lon'] > 180) $point['lon'] -= 360;
//while ($point['lon'] < -180) $point['lon'] += 360;
$xtile = (($point['lon'] + 180) / 360) * pow(2, $zoom);	// Расчет X (колонки). Значение нормализуется к [0, 1] и умножается на количество тайлов.
$ytile = (1 - log(tan(deg2rad($point['lat'])) + 1 / cos(deg2rad($point['lat']))) / M_PI) /2 * pow(2, $zoom);	// Расчет Y (строки) через логарифмическую функцию проекции Меркатора
// Возвращаем float для возможности функционирования алгоритма Лианга-Барски
if($real) return array($xtile,$ytile);
return array(floor($xtile),floor($ytile));
}; // end function coord2tileNum


function nextZoom($xy){
/* Возвращает четыре номера тайлов следующего (большего) масштаба
https://wiki.openstreetmap.org/wiki/Slippy_map_tilenames#Resolution_and_Scale
Получает массив номера тайла (x,y)
*/
$nextZoom[0] = array(2*$xy[0],2*$xy[1]);	// левый верхний тайл
$nextZoom[1] = array(2*$xy[0]+1,2*$xy[1]);	// правый верхний тайл
$nextZoom[2] = array(2*$xy[0],2*$xy[1]+1);	// левый нижний тайл
$nextZoom[3] = array(2*$xy[0]+1,2*$xy[1]+1);	// правый нижнй тайл
return $nextZoom;
}; // end function nextZoom


function tileNum2tileNum($zFrom,$xFrom,$yFrom,$zTo):array{
// Для тайла From возвращает массив тайлов To масштаба $zTo, которые покрывают тайл From
$dZ = $zTo - $zFrom;
if($dZ>0){	// к большему масштабу - много тайлов
	$xy = array($xFrom,$yFrom);
	$level = nextZoom($xy);
	$zFrom++;
	$level = array_map(function ($tileNum) use($zFrom) {
		return array('x'=>$tileNum[0],'y'=>$tileNum[1],'z'=>$zFrom);
	},$level);
	//echo "level:"; print_r($level); echo "\n";
	if($zFrom<$zTo){
		$nextLevel = array();
		foreach($level as $tileNum){
			$nextLevel = array_merge($nextLevel,tileNum2tileNum($zFrom,$tileNum['x'],$tileNum['y'],$zTo));
		};
		return $nextLevel;
	};
	return $level;
}
else{	// к меньшему или тому же масштабу - один тайл
	// Не нулевой ли масштаб был - проверять не будем.
	$x = floor($xFrom*(2**$dZ));
	$y = floor($yFrom*(2**$dZ));
	$z = $zFrom+$dZ;
	$level = array('z'=>$z,'x'=>$x,'y'=>$y);
	return array($level);
};
}; // end function tileNum2tileNum


function bearing($pair) {
/* Азимут между точками
$pair = array(array($lon,$lat),array($lon,$lat))
*/
//echo "<pre>"; print_r($pair); echo "</pre>";
$lat1 = deg2rad($pair[0][1]);
$lat2 = deg2rad($pair[1][1]);
$lon1 = deg2rad($pair[0][0]);
$lon2 = deg2rad($pair[1][0]);
//echo "lat1=$lat1; lat2=$lat2; lon1=$lon1; lon2=$lon2;<br>\n";

$y = sin($lon2 - $lon1) * cos($lat2);
$x = cos($lat1) * sin($lat2) - sin($lat1) * cos($lat2) * cos($lon2 - $lon1);
//echo "x=$x; y=$y;<br>\n";

$bearing = rad2deg(atan2($y, $x));
//echo "$bearing<br>";
if($bearing >= 360) $bearing = $bearing-360;
elseif($bearing < 0) $bearing = $bearing+360;

return $bearing;
} // end function bearing


function equirectangularDistance($from,$to){
/* https://www.movable-type.co.uk/scripts/latlong.html
Расстояние между двумя точками, выраженными координатами.
Меркатор на сфере
from,to: [lon: xx, lat: xx], degrees
return distanse in meters
*/
$fi1 = deg2rad($from['lat']);
$fi2 = deg2rad($to['lat']);
$dLambda = deg2rad($to['lon']-$from['lon']);
$R = 6371000;	// метров
$x = $dLambda * cos(($fi1+$fi2)/2);
$y = ($fi2-$fi1);
$d = sqrt($x*$x + $y*$y) * $R;	// метров
return $d;
} // end function equirectangularDistance


function destinationPoint($from,$distance,$bearing){
/* http://www.movable-type.co.uk/scripts/latlong.html
Координаты точки на расстоянии в направлении по дуге большого круга.
Земля -- шар.
from: [lon: xx, lat: xx], degrees
distance: meters
bearing: clockwise from north degrees
*/
$R = 6371000;	// метров
$bearing = deg2rad($bearing);
$fi1 = deg2rad($from['lat']);
$lambda1 = deg2rad($from['lon']);
$sigma = $distance / $R; // angular distance in radians
$fi2 = asin( sin($fi1)*cos($sigma) + cos($fi1)*sin($sigma)*cos($bearing));
$lambda2 = $lambda1 + atan2(sin($bearing)*sin($sigma)*cos($fi1),cos($sigma)-sin($fi1)*sin($fi2));
return array('lon'=> rad2deg($lambda2), 'lat'=> rad2deg($fi2));
} // end function destinationPoint

function checkInBounds($z,$x,$y,$bounds){
/*
$bounds - массив массивов координат углов, 
{"leftTop":{"lat":lat,"lng":lng},"rightBottom":{"lat":lat,"lng":lng}}
*/
//echo "[checkInBounds] $z,$x,$y; bounds:<pre>"; print_r($bounds); echo "</pre><br>\n";
if(!$bounds) return true;
$anti = false;
if($bounds['leftTop']['lng']>0 and $bounds['rightBottom']['lng']<0) {	// граница переходит антимередиан
	$bounds['rightBottom']['lng'] += 360;
	$anti = true;
};
$lefttopTile = tileNum2degree($z,$x,$y);	// array('lon'=>lon_deg,'lat'=>lat_deg)
if($anti and $lefttopTile['lon']<0) $lefttopTile['lon'] += 360;
// нижняя граница выше верха тайла или правая граница левее лева тайла
//echo "[checkInBounds] lefttopTile:<pre>"; print_r($lefttopTile); echo "</pre><br>\n";
if(($bounds['rightBottom']['lat'] > $lefttopTile['lat']) or ($bounds['rightBottom']['lng'] < $lefttopTile['lon'])){
	//echo "[checkInBounds] lefttopTile: выше или левее <br>\n";
	return false;	// выше или левее
};
$rightbottomTile = tileNum2degree($z,$x+1,$y+1);	// array('lon'=>lon_deg,'lat'=>lat_deg)
if($anti and $rightbottomTile['lon']<0) $rightbottomTile['lon'] += 360;
// верхняя граница ниже низа тайла или левая граница правее права тайла
if(($bounds['leftTop']['lat'] < $rightbottomTile['lat']) or ($bounds['leftTop']['lng'] > $rightbottomTile['lon'])) {
	//echo "[checkInBounds] lefttopTile: правее или ниже <br>\n";
	return false;	// правее или ниже
};
return true;
}; // end function checkInBounds


function normalizeLongitudeDelta(float $lon1, float $lon2): array{
/* Нормализует разницу долгот для корректного прохождения через антимеридиан.
*/
$delta = $lon2 - $lon1;
// Если кратчайший путь пересекает антимеридиан
if ($delta > 180) {	// Сдвигаем вторую точку на 360 градусов назад
    return [$lon1, $lon2 - 360];
} 
elseif ($delta < -180) {	// Сдвигаем вторую точку на 360 градусов вперед
    return [$lon1, $lon2 + 360];
};
return [$lon1, $lon2];
}; // end function normalizeLongitudeDelta


function checkAxisClip(float $d, float $pMin, float $pMax, float $tEnter, float $tExit): array {
/* Вспомогательная функция для алгоритма Лианга-Барски.
Реализацию алгоритма предложил GigaChat. Я почти понял.
*/
// Отрезок параллелен границе. Если он вне границ тайла — пересечения нет.
if ($d == 0) return array(($pMin <= 0 && $pMax >= 0),$tEnter,$tExit);

$t0 = $pMin / $d;
$t1 = $pMax / $d;
//echo "[checkAxisClip] t0=$t0; t1=$t1\n";

if ($t0 > $t1) {
	$temp = $t0;
	$t0 = $t1;
	$t1 = $temp;
};

if ($t0 > $tEnter) $tEnter = $t0;
if ($t1 < $tExit) $tExit = $t1;

return array($tEnter<=$tExit,$tEnter,$tExit);
}; // end function checkAxisClip


function tilesByStretch(array $stretch, int $z, int $tileSize = 256): array {
/* Возвращает номера всех тайлов, через которые проходит отрезок, с учетом пересечения антимеридана.

Это задача растеризации линии на прямоугольной сетке, которая обычно решается алгоритмом Брезенхема.
Однако, алгоритм Брезенхема будет пропускать ячейки сетки, лишь слегка задетые линией, потому что
там шаг алгоритма равен ячейке. А нам надо получить строго все тайлы, задетые отрезком.
Поэтому здесь определяется прямоугольник тайлов, внутри которого находится отрезок, а потом
каждый тайл проверяется на пересечение его отрезком алгоритмом Лианга-Барски.
Поскольку всё в системе координат номеров тайлов, то это работает только в проекции Меркатора, а
отрезок - это локсодромия. Но на небольших расстояниях пофиг.

Интересно, а зачем оно возвращает столь странный результат: 'x:y'=>['x'=>,'y'=>] ?
Достаточно же 'x:y'?
*/
// 1. Нормализуем долготы для устранения скачка на +/- 180 градусах
list($stretch['from']['lon'], $stretch['to']['lon']) = normalizeLongitudeDelta($stretch['from']['lon'], $stretch['to']['lon']);
//echo "normStartLon=$normStartLon; normEndLon=$normEndLon;\n";

// 2. Переводим концы в глобальные тайловые координаты
list($tx1, $ty1) = coord2tileNum($stretch['from'], $z,true);	// требуется указать, что нам нужно значение номера тайла в виде действительного числа
list($tx2, $ty2) = coord2tileNum($stretch['to'], $z,true);
//echo "tx1, ty1: $tx1, $ty1; tx2, ty2: $tx2, $ty2\n";

// Если обе точки попали в один тайл, возвращаем его сразу
// Однако, номера тайлов у нас действительные числа.
$tx1I=(int)$tx1; $ty1I=(int)$ty1; $tx2I=(int)$tx2; $ty2I=(int)$ty2;
if ($tx1I == $tx2I and $ty1I == $ty2I) {
	return array("$tx1I:$ty1I" => array('x' => $tx1I, 'y' => $ty1I));
;}

// 3. Определяем границы поиска. 
// Важно использовать floor() и ceil(), так как tx могут быть отрицательными после нормализации.
$minX = (int)floor(min($tx1, $tx2));	// здесь мы переходим к целым номерам тайлов
$maxX = (int)floor(max($tx1, $tx2));
$minY = (int)floor(min($ty1, $ty2));
$maxY = (int)floor(max($ty1, $ty2));
//echo "minX=$minX;maxX=$maxX;\n";
//echo "minY=$minY;maxY=$maxY;\n";
// Параметрическое уравнение линии: P(t) = P1 + t * (P2 - P1), где t от 0 до 1
$dx = $tx2 - $tx1;
$dy = $ty2 - $ty1;

$tilesMap = [];
// Проходим по всем потенциально затронутым тайлам
for ($i = $minX; $i <= $maxX; $i++) {
	for ($j = $minY; $j <= $maxY; $j++) {
		// Границы текущего тайла в системе координат номеров тайлов
		$tileLeft = $i;
		$tileRight = $i + 1;
		$tileTop = $j;
		$tileBottom = $j + 1;
		//echo "Границы текущего тайла tileTop=$tileTop; tileRight=$tileRight; tileBottom=$tileBottom; tileLeft=$tileLeft;\n";

		$tEnter = 0.0;	// Параметр входа прямой в прямоугольные границы параметрического уравнения прямой. 
		$tExit = 1.0;	// Параметр выхода прямой из границ
		// Алгоритм Лианга-Барски (Liang-Barsky) для отсечения отрезка прямоугольником
		// Проверяем пересечение по оси X
		list($collision,$tEnter,$tExit) = checkAxisClip($dx, $tileLeft - $tx1, $tileRight - $tx1, $tEnter, $tExit);
		//echo "пересечение по оси X: collision=$collision; tEnter=$tEnter; tExit=$tExit;\n";
		// Проверяем пересечение по оси Y
		list($res,$tEnter,$tExit) = checkAxisClip($dy, $tileTop - $ty1, $tileBottom - $ty1, $tEnter, $tExit);
		if ($collision and !$res) $collision = false;
		//echo "пересечение по оси Y: res=$res; collision=$collision; tEnter=$tEnter; tExit=$tExit;\n";
		if ($collision) {
			// Приводим индекс тайла X обратно к стандартному диапазону [0, 2^z - 1]
			// Поскольку глобальная разграфка тайлов циклична, индекс XX должен лежать в пределах
			// от 00 до 2z−12z−1. Оператор остатка от деления % в PHP ведет себя непредсказуемо
			// с отрицательными числами, поэтому используется двойное приведение
			// (($i % (1 << $z)) + (1 << $z)) % (1 << $z).
			// Это гарантирует, что тайл с индексом X=−1X=−1 превратится в последний тайл ряда,
			// а X=2zX=2z — в первый.
			$realTileX = (int)(($i % (1 << $z)) + (1 << $z)) % (1 << $z);
			$key = $realTileX . ':' . $j;

			// Используем массив вместо in_array для высокой производительности
			// Вместо массива и функции in_array() для проверки уникальности используется
			// временный ассоциативный массив $tilesMap.
			// Это предотвращает дублирование тайлов при поиске и дает огромный прирост производительности на высоких зумах.
			if (!isset($tilesMap[$key])) {
				$tilesMap[$key] = ['x' => $realTileX, 'y' => $j];
			};
		};
	};
};
return $tilesMap;
}; // end function tilesByStretch


//function tileBorderIntersection($stretch,$tile,$zoom){
/* Возвращает точку пересечения границы тайла $tile,$zoom отрезком $controlLength
$stretch = array('from'=>array('lat'=>0,'lon'=>0),'to'=>array('lat'=>0,'lon'=>0));
*/
/*
// Константа максимальной широты для проекции Меркатора (во избежание бесконечности tan())
$MAX_LAT = 85.05112878;
    
// Ограничиваем входные широты допустимым диапазоном
$stretch['from']['lat'] = max(min($stretch['from']['lat'], $MAX_LAT), -$MAX_LAT);
$stretch['to']['lat'] = max(min($stretch['to']['lat'], $MAX_LAT), -$MAX_LAT);
//echo "[tileBorderIntersection] stretch:"; print_r($stretch); echo "\n";

$numTiles = pow(2, $zoom);
$tileSize = 256; // Стандартный размер тайла в пикселях

/*
В этой системе верхний левый угол карты — (0, 0).
Эту функцию написал GigaChat. Оно сказало:
"Географические координаты переводятся в пиксели глобальной карты меркатора. Это необходимо, 
так как тайлы представляют собой идеальные квадраты именно в пиксельной сетке, тогда как в 
градусах они сильно искажены к полюсам."
*//*
$geoToPixel = function ($point) use ($numTiles, $tileSize, $MAX_LAT){
/* Преобразует lat/lon в пиксельные координаты глобального пространства (Global Pixel Space).
*//*
	$point['lat'] = max(min($point['lat'], $MAX_LAT), -$MAX_LAT);	// Обрезаем широту, чтобы не выйти за пределы проекции
	$x = ($point['lon'] + 180.0) / 360.0 * $numTiles * $tileSize;	// количество пикселов от начала мира по широте
	$sinLat = sin(deg2rad($point['lat']));
	$y = (0.5 - log((1 + $sinLat) / (1 - $sinLat)) / (4 * M_PI)) * $numTiles * $tileSize;	// количество пикселов от начала мира по долготе
	return ['x' => $x, 'y' => $y];
};

$pixelToGeo = function ($px,$py) use ($numTiles, $tileSize, $MAX_LAT){
/* Преобразует пиксельные координаты глобального пространства обратно в lat/lon.
*//*
	$lon = $px / ($numTiles * $tileSize) * 360.0 - 180.0;

	$mercN = M_PI - 2 * M_PI * $py / ($numTiles * $tileSize);
	$lat = rad2deg(atan(sinh($mercN)));

	// Защита от редких вычислительных погрешностей
	if ($lat > $MAX_LAT) $lat = $MAX_LAT;
	if ($lat < -$MAX_LAT) $lat = -$MAX_LAT;

	return ['lat' => $lat, 'lon' => $lon];
};

// 1. Переводим концы отрезка в пиксели
$p1 = $geoToPixel($stretch['from']);
$p2 = $geoToPixel($stretch['to']);

// 2. Определяем границы тайла в пиксельном пространстве
$minX = $tile[0] * $tileSize;
$maxX = ($tile[0] + 1) * $tileSize;
$minY = $tile[1] * $tileSize;
$maxY = ($tile[1] + 1) * $tileSize;

// Проверяем, лежит ли вторая точка строго внутри тайла
if($p2['x'] > $minX && $p2['x'] < $maxX &&	
	$p2['y'] > $minY && $p2['y'] < $maxY) return null;

// Если обе точки совпадают и лежат на границе, пересечения как движения линии нет
if ($p1['x'] === $p2['x'] && $p1['y'] === $p2['y']) return null;

// 3. Линейный алгоритм Лианга-Барски для отсечения линии прямоугольником
// dx, dy — вектор направления отрезка
$dx = $p2['x'] - $p1['x'];
$dy = $p2['y'] - $p1['y'];

$tE = 0.0; // Параметр входа луча в окно (Enter)
$tL = 1.0; // Параметр выхода луча из окна (Leave)

    // Вспомогательная функция проверки одного края
$clip = function ($p,$q,&$tE,&$tL){
	if (abs($p) < 1e-9) { 
		// Линия параллельна краю
		return $q >= 0; // Внутри окна или на невидимой границе
	}
    
	$r = $q / $p;

	if ($p < 0) {
		// Движемся слева направо или сверху вниз (вход в окно)
		if ($r > $tL) return false;
		//if ($r > $tE) $tE = $r;	// ?
	} 
	else {
		// Движемся справа налево или снизу вверх (выход из окна)
		if ($r < $tE) return false;
		//if ($r < $tL) $tL = $r;	// ?
	};
	return true;
};

// Левый край (x = minX). Чтобы попасть внутрь, px должен быть >= minX -> px - minX >= 0
if (!$clip(-$dx, $p1['x'] - $minX, $tE, $tL)) return null;
// Правый край (x = maxX). px <= maxX -> maxX - px >= 0
if (!$clip($dx, $maxX - $p1['x'], $tE, $tL)) return null;
// Верхний край (y = minY). py >= minY -> py - minY >= 0
if (!$clip(-$dy, $p1['y'] - $minY, $tE, $tL)) return null;
// Нижний край (y = maxY). py <= maxY -> maxY - py >= 0
if (!$clip($dy, $maxY - $p1['y'], $tE, $tL)) return null;

// Если параметр tE изменился, значит первая точка была вне тайла, а линия входит в него.
// По условию задачи первый конец внутри, поэтому нам нужно только значение tL (точка выхода).
if ($tL < $tE || $tL > 1.0) return null;

// 4. Вычисляем координаты точки пересечения
$ix = $p1['x'] + $dx * $tL;
$iy = $p1['y'] + $dy * $tL;

// Округление убирает артефакты плавающей запятой при попадании ровно на границу
$ix = round($ix, 6);
$iy = round($iy, 6);

// 5. Возвращаем гео-координаты
return $pixelToGeo($ix, $iy);
};
*/

function geoToGlobalPixels($point,$zoom,$tileSize=256){
/* Преобразует геокоординаты в глобальные пиксели заданного зума.
$point = array('lat'=>,'lon'=>) - точка в географических координатах
$zoom Уровень зума
return array [x => int, y => int]
 */
// Ограничиваем широту диапазоном проекции Меркатора,
// чтобы избежать математических ошибок вблизи полюсов
if ($point['lat'] > 85.05112878) {
$point['lat'] = 85.05112878;
}
if ($point['lat'] < -85.05112878) {
$point['lat'] = -85.05112878;
}

$n = pow(2, $zoom);
$worldSize = $n * $tileSize;

$x = ($point['lon'] + 180.0) / 360.0 * $worldSize;

$sinLat = sin(deg2rad($point['lat']));
$y = (0.5 - log((1 + $sinLat) / (1 - $sinLat)) / (4 * M_PI)) * $worldSize;

return array('x' => (int)round($x),'y' => (int)round($y));
}; // end function geoToGlobalPixels


function globalPixelsToGeo($point,$zoom,$tileSize=256){
/* Преобразует пиксельные координаты глобального пространства обратно в lat/lon.
$point = array('x'=>,'y'=>) - точка в пиксельных координатах
$zoom Уровень зума
return array [lat => float, lon => float]
*/
// Константа максимальной широты для проекции Меркатора (во избежание бесконечности tan())
$MAX_LAT = 85.05112878;
$numTiles = pow(2, $zoom);

$lon = $point['x'] / ($numTiles * $tileSize) * 360.0 - 180.0;

$mercN = M_PI - 2 * M_PI * $point['y'] / ($numTiles * $tileSize);
$lat = rad2deg(atan(sinh($mercN)));

// Защита от редких вычислительных погрешностей
if ($lat > $MAX_LAT) $lat = $MAX_LAT;
if ($lat < -$MAX_LAT) $lat = -$MAX_LAT;

return ['lat' => $lat, 'lon' => $lon];
}; // emd function globalPixelsToGeo


function globalPixelsTOtileNum($globalPixelPoint,$tileSize=256){
/* Преобразует точку в координатах глобальных пикселей 
в номер тайла того масштаба, в котором координаты, и координаты GD пикселя внутри тайла.
$globalPixelPoint = array('x'=>,'y'=>)
При попадании точки на границу тайла - возвращает "следующий" тайл, т.е. координату 0, а не 255
*/
$tileNum['x'] = intdiv($globalPixelPoint['x'],$tileSize);
$tileNum['y'] = intdiv($globalPixelPoint['y'],$tileSize);
$pixelPoint['x'] = $globalPixelPoint['x']%$tileSize;
$pixelPoint['y'] = $globalPixelPoint['y']%$tileSize;
return array($tileNum,$pixelPoint);
}; // end function globalPixelsTOtileNum


function globalPixelsTOtileLocal($pointPIX,$tile,$tileSize=256){
/* возвращает локальные координаты внутри указанного тайла точки,
указанной глобальными пиксельными координатами 

$pointPIX = array('x'=>int,'y'=>int)
$tile = array('x'=>int,'y'=>int)

Локальные координаты не обязательно находятся внутри тайла, т.е., могут быть и отрицательными, 
и больше размеров тайла
*/
$tileX = $tile['x'] * $tileSize;
$tileY = $tile['y'] * $tileSize;
$pointX = $pointPIX['x'] - $tileX;
$pointY = $pointPIX['y'] - $tileY;
return(array('x'=>$pointX,'y'=>$pointY));
};


function getLinePixels($from,$to,$Br=false){
/* алгоритм 2D DDA (Digital Differential Analyzer) в целых числах
Это алгоритм Брезенхама с примочкой.
С $Br=true это будет алгоритм Брезенхама

С $Br=false рисует ступенчатую линию, никогда по диагонали. Факт диагонального шага проверяется
и один из углов диагонали заполняется пикселем. 
Гарантирует, что все пиксели, затронутые прямой, будут отмечены.

$from: [x => int, y => int]
$to: [x => int, y => int]
Возвращает координаты в формате [x => int, y => int], совместимом с библиотекой GD.
*/
$x1 = (int)$from['x']; 
$y1 = (int)$from['y']; 
$x2 = (int)$to['x']; 
$y2 = (int)$to['y'];

$points = [];
// Разница координат
$dx = $x2 - $x1;
$dy = $y2 - $y1;

// Текущая позиция на сетке
$x = $x1;
$y = $y1;

// Добавляем стартовую точку
$points[] = array('x'=>$x, 'y'=>$y);
// Если точки совпадают, возвращаем стартовую
if($dx == 0 and $dy == 0) return $points;
        
// Определяем направление движения (1, -1 или 0)
if($dx > 0) $step_x = 1;
elseif($dx < 0)$step_x = -1;
else $step_x = 0;
if($dy > 0) $step_y = 1;
elseif($dy < 0)$step_y = -1;
else $step_y = 0;
    
// Модули разностей для расчета шагов
$abs_dx = abs($dx);
$abs_dy = abs($dy);
    
// Ошибка накопления (scaled error)
// Начинаем с центра пикселя, поэтому базовая ошибка равна разности
$err = $abs_dx - $abs_dy;
    
// Количество шагов равно сумме проекций (в худшем случае пройдем по L1-метрике)
// Но мы будем двигаться, пока не достигнем финальной точки
while($x != $x2 or $y != $y2){
	// Удваиваем ошибку для проверки шагов по каждой оси
	$err2 = 2 * $err;

	// Флаги, фиксирующие, куда алгоритм собирается сделать шаг
	$step_done_x = false; $step_done_y = false;

	// Тут может быть шаг по горизонтали И шаг по вертикали.
	// Т.е., для диагонального шага не проверяется, _точно_ ли он прошёл через углы диагональных ячеек.
	// Вместо этого в какой-нибудь угол добавляется закрашенная ячейка (пиксель).
	if($err2 > -$abs_dy){
		$err -= $abs_dy;
		$x += $step_x;
		$step_done_x = true;
	};
	if($err2 < $abs_dx){
		$err += $abs_dx;
		$y += $step_y;
		$step_done_y = true;
	};
	// Добавляем основную точку текущего шага
	$points[] = array('x'=>$x, 'y'=>$y);
	// Если алгоритм сделал диагональный шаг (одновременно изменились X и Y),
	// значит, линия пересекла угол или прошла через стык.
	// В обычном Брезенхеме мы бы просто пошли по диагонали.
	// В суперпокрытии мы ДОПОЛНИТЕЛЬНО добавляем промежуточный пиксель.
	if($Br) continue;
	if($step_done_x and $step_done_y){
		// Проверяем, какой пиксель был ближе к идеальной линии
		// Если err > 0 после шага по X, значит горизонтальный шаг преобладал
		if(($err - $abs_dx + $abs_dy) > 0) $points[] = array('x'=>$x, 'y'=>($y-$step_y));
		else $points[] = array('x'=>($x - $step_x), 'y'=>$y);
	};
};
return $points;
}; // end function getLinePixels


function rasterizeEarthLineInZoom($fromGeo,$toGeo,$zoom,$tileSize=256){
/* Растеризация линии, выраженной географическими координатами, по сетке пикселей указанного масштаба.
Разумеется, в проекции WGS84.
Возвращает массив array(array('x'=>$curX,'y'=>$curY))
*/
// Преобразование географических координат в условные: координаты глобальной сетки пикселей заданного zoom
$fromPix = geoToGlobalPixels($fromGeo, $zoom,$tileSize);
$toPix = geoToGlobalPixels($toGeo, $zoom,$tileSize);
//echo "[rasterizeEarthLineInZoom] fromPix:"; var_dump($fromPix); echo "\n";
//echo "[rasterizeEarthLineInZoom] toPix:"; var_dump($toPix); echo "\n";

// Тут просто растеризация абстрактой линии по абстрактной прямоугольной сетке
return getLinePixels($fromPix, $toPix);	// раздельным перемещением по x и y. Все ячейки будут возвращены.
}; // end function rasterizeEarthLineInZoom




?>

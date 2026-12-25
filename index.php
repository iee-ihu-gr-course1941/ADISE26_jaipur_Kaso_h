<?php
// Start page. The game itself is played only through jaipur.php.

// ftiaxnoume to url tou api apo ton server pou trexei, gia na douleuei kai topika kai sto users
$scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off') ? 'https' : 'http';
$folder = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : $_SERVER['SERVER_NAME'];
$api = $scheme . '://' . $host . $folder . '/jaipur.php';
// htmlspecialchars gia na min mporei kapoios na valei html mesa apo to Host header
$api = htmlspecialchars($api);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Jaipur Web API</title>
</head>
<body>
    <h1>Jaipur Web API</h1>
    <p>Jaipur is a card game for two players. This project has no graphical interface:
       the game is played only through a JSON API, with curl or Postman.</p>

    <p>API address: <code><?php echo $api; ?></code></p>

    <p>For example, to log in:</p>
    <pre>curl -X POST <?php echo $api; ?>/players -d '{"username":"kaso"}'</pre>

    <p>The full documentation of the API is in the README of the project on GitHub:<br>
       <a href="https://github.com/iee-ihu-gr-course1941/ADISE26_jaipur_Kaso_h">github.com/iee-ihu-gr-course1941/ADISE26_jaipur_Kaso_h</a></p>

    <p>ADISE26 - Kaso Hodaj</p>
</body>
</html>

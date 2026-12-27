<?php declare(strict_types=1); $id=(int)($_GET['id']??0); header('Location: gruppe.php'.($id?'?id='.$id:''), true, 301); exit;

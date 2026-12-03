<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";


$posts = Store::all('posts');

for ($i=0; $i < count($posts); $i++) {
    if ($posts[$i]->hidden == true) {
        $imageName = ($posts[$i]->image ?? null) ?: ('post' . $posts[$i]->id . '.png');
        chmod("../posts/" . $imageName, 0640);
    }
}

?>
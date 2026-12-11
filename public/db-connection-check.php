<?php
require __DIR__."/../vendor/autoload.php";
$app=require __DIR__."/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
header("Content-Type: application/json");
echo json_encode(["database"=>DB::connection()->getDatabaseName(),"host"=>config("database.connections.mysql.host"),"port"=>config("database.connections.mysql.port"),"proposal_count"=>DB::table("student_research_proposals")->count(),"proposal_3_field"=>DB::table("student_research_proposals")->where("id",3)->value("research_field")],JSON_PRETTY_PRINT);

<?php
header("Content-Type: application/json; charset=UTF-8");
echo json_encode(["status" => "online", "service" => "Payoneer Backend API"]);
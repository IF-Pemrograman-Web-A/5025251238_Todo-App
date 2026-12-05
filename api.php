<?php

/**
 * REST API Todo (E06)
 *
 * GET    api.php/todos          -> daftar todo milik user (?shared=1 untuk todo shared)
 * GET    api.php/todos/{id}     -> satu todo
 * POST   api.php/todos          -> buat todo baru
 * PUT    api.php/todos/{id}     -> ganti seluruh todo
 * PATCH  api.php/todos/{id}     -> ubah sebagian todo
 * DELETE api.php/todos/{id}     -> hapus todo
 *
 * Auth: header "X-API-Key: <key>"
 *
 * @var PDO $pdo
 */
require "config.php";
header("Content-Type: application/json");

// API key -> id user (demo)
const API_KEYS = ["key-andi" => 1, "key-budi" => 2, "key-citra" => 3];

function send(int $code, $data = null)
{
    http_response_code($code);
    if ($data !== null) echo json_encode($data);
    exit;
}

function fail(int $code, string $msg)
{
    send($code, ["error" => $msg]);
}

// ubah baris database jadi JSON yang rapi
function todo(array $t): array
{
    return [
        "id"        => (int)$t["id"],
        "user_id"   => (int)$t["user_id"],
        "text"      => $t["text"],
        "done"      => (bool)$t["done"],
        "shared"    => (bool)$t["shared"],
        "remind_at" => $t["remind_at"],
        "image"     => $t["image"] ? "uploads/" . $t["image"] : null,
        "alt"       => $t["alt"],
    ];
}

// cek isi body; $full = true berarti PUT/POST (field yang tidak dikirim diisi default)
function validate(array $in, bool $full): array
{
    $out = [];
    if ($full || array_key_exists("text", $in)) {
        $text = is_string($in["text"] ?? null) ? trim($in["text"]) : "";
        if ($text === "" || mb_strlen($text) > 200) fail(422, "text wajib diisi (maks 200 karakter)");
        $out["text"] = $text;
    }
    foreach (["done", "shared"] as $k) {
        if (array_key_exists($k, $in)) {
            if (!is_bool($in[$k])) fail(422, "$k harus true atau false");
            $out[$k] = (int)$in[$k];
        } elseif ($full) {
            $out[$k] = 0;
        }
    }
    if ($full || array_key_exists("remind_at", $in)) {
        $r = $in["remind_at"] ?? null;
        if ($r !== null && (!is_string($r) || !strtotime($r))) fail(422, "remind_at bukan tanggal yang valid");
        $out["remind_at"] = $r ? date("Y-m-d H:i:s", strtotime($r)) : null;
    }
    if ($full || array_key_exists("alt", $in)) {
        $out["alt"] = trim((string)($in["alt"] ?? ""));
    }
    return $out;
}

try {
    // 1. Autentikasi pakai API key
    $key = $_SERVER["HTTP_X_API_KEY"] ?? "";
    if ($key === "") fail(401, "API key tidak ada (pakai header X-API-Key)");
    if (!isset(API_KEYS[$key])) fail(401, "API key salah");
    $uid = API_KEYS[$key];

    $st = $pdo->prepare("SELECT id FROM users WHERE id = ?");
    $st->execute([$uid]);
    if (!$st->fetch()) fail(404, "User tidak ditemukan");

    // 2. Routing: /todos atau /todos/{id}
    $method = $_SERVER["REQUEST_METHOD"];
    $path   = trim($_SERVER["PATH_INFO"] ?? "", "/");
    if (!preg_match('#^todos(/(\d+))?$#', $path, $m)) fail(404, "Endpoint tidak ditemukan");
    $id = isset($m[2]) ? (int)$m[2] : null;

    // 3. Body JSON untuk POST, PUT, PATCH
    $body = [];
    if (in_array($method, ["POST", "PUT", "PATCH"])) {
        $body = json_decode(file_get_contents("php://input"), true);
        if (!is_array($body)) fail(400, "Body harus JSON yang valid");
    }

    // 4. /todos
    if ($id === null) {
        if ($method === "GET") {
            if (isset($_GET["shared"])) {
                $st = $pdo->query("SELECT * FROM todos WHERE shared = 1 ORDER BY id");
            } else {
                $st = $pdo->prepare("SELECT * FROM todos WHERE user_id = ? ORDER BY id");
                $st->execute([$uid]);
            }
            send(200, array_map("todo", $st->fetchAll()));
        }
        if ($method === "POST") {
            $d  = validate($body, true);
            $st = $pdo->prepare("INSERT INTO todos (user_id, text, done, shared, remind_at, alt)
                                 VALUES (?,?,?,?,?,?) RETURNING *");
            $st->execute([$uid, $d["text"], $d["done"], $d["shared"], $d["remind_at"], $d["alt"]]);
            $new = $st->fetch();
            header("Location: api.php/todos/" . $new["id"]);
            send(201, todo($new));
        }
        header("Allow: GET, POST");
        fail(405, "Method $method tidak diizinkan");
    }

    // 5. /todos/{id}: cari todo dulu
    $st = $pdo->prepare("SELECT * FROM todos WHERE id = ?");
    $st->execute([$id]);
    $t = $st->fetch();
    if (!$t) fail(404, "Todo $id tidak ditemukan");

    $mine = $t["user_id"] == $uid;
    if ($method === "GET") {
        if (!$mine && !$t["shared"]) fail(403, "Ini bukan todo kamu");
        send(200, todo($t));
    }
    if (!in_array($method, ["PUT", "PATCH", "DELETE"])) {
        header("Allow: GET, PUT, PATCH, DELETE");
        fail(405, "Method $method tidak diizinkan");
    }
    if (!$mine) fail(403, "Ini bukan todo kamu");

    if ($method === "DELETE") {
        if ($t["image"]) @unlink(UPLOAD_DIR . basename($t["image"]));
        $pdo->prepare("DELETE FROM todos WHERE id = ?")->execute([$id]);
        send(204);
    }

    // PUT = semua field diganti, PATCH = hanya field yang dikirim
    $d = validate($body, $method === "PUT");
    if (!$d) fail(422, "Tidak ada field yang diubah");
    $set = implode(", ", array_map(fn($k) => "$k = ?", array_keys($d)));
    $st  = $pdo->prepare("UPDATE todos SET $set WHERE id = ? RETURNING *");
    $st->execute([...array_values($d), $id]);
    send(200, todo($st->fetch()));
} catch (PDOException $e) {
    fail(500, "Kesalahan database");
}

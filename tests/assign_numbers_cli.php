<?php
// Pembantu uji AC-22: memberi nomor anggota pada satu akun TEPAT pada waktu mulai yang ditentukan,
// sehingga banyak proses memanggilnya pada detik yang sama (memicu bentrok nomor yang sebenarnya).
// Pemakaian: php tests/assign_numbers_cli.php <epoch_mulai_float> <user_id>
require __DIR__ . '/../src/bootstrap.php';
[, $start, $id] = $argv;
while (microtime(true) < (float) $start) {
    usleep(200);
}
$number = UserRepository::assignMemberNumber((int) $id);
echo $number, ' ', UserRepository::$numberCollisions, "\n";

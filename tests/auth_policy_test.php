<?php

define('AUTH_SKIP_SESSION', true);
require_once __DIR__ . '/../includes/auth.php';

$checks = [
    role_can_access('admin', 'nilai'),
    role_home('dosen') === 'nilai.php',
    role_can_access('dosen', 'nilai'),
    !role_can_access('dosen', 'krs'),
    !role_can_access('dosen', 'transkrip'),
    !role_can_access('dosen', 'kelas'),
    !role_can_access('dosen', 'mahasiswa'),
    !role_can_access('dosen', 'dosen'),
    !role_can_access('dosen', 'matakuliah'),
    !role_can_access('dosen', 'prodi'),
    !role_can_access('dosen', 'fakultas'),
    !role_can_access('dosen', 'index'),
    role_can_access('mahasiswa', 'transkrip'),
    !role_can_access('mahasiswa', 'nilai'),
    role_can_manage('admin', 'krs'),
    !role_can_manage('admin', 'nilai'),
    role_can_manage('admin', 'dosen'),
    role_can_manage('dosen', 'nilai'),
    !role_can_manage('dosen', 'krs'),
    !role_can_manage('dosen', 'mahasiswa'),
];

if (in_array(false, $checks, true)) {
    throw new RuntimeException('Auth policy gagal.');
}

echo "Auth policy OK\n";

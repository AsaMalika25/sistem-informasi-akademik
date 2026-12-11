<?php
require_once __DIR__ . '/../includes/krs_rules.php';

$checks = [
    krs_current_term(2026, new DateTimeImmutable('2026-12-11')) === ['semester' => 1, 'periode' => '2026/27'],
    krs_current_term(2026, new DateTimeImmutable('2027-06-30')) === ['semester' => 2, 'periode' => '2026/27'],
    krs_current_term(2026, new DateTimeImmutable('2027-07-01')) === ['semester' => 3, 'periode' => '2027/28'],
    krs_current_term(2025, new DateTimeImmutable('2027-06-30')) === ['semester' => 4, 'periode' => '2026/27'],
    krs_current_term(2024, new DateTimeImmutable('2026-12-11')) === ['semester' => 5, 'periode' => '2026/27'],
    krs_target_sks(1) === 24,
    krs_target_sks(8) === 24,
    krs_target_sks(9) === 0,
];

if (in_array(false, $checks, true)) {
    throw new RuntimeException('Perhitungan semester dan periode KRS gagal.');
}

echo "Perhitungan semester KRS OK\n";

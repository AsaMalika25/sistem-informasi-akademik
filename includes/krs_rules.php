<?php

function krs_current_term(int $angkatan, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
    $year = (int) $today->format('Y');
    $academic_year = (int) $today->format('n') >= 7 ? $year : $year - 1;

    return [
        'semester' => ($academic_year - $angkatan) * 2 + ((int) $today->format('n') >= 7 ? 1 : 2),
        'periode' => sprintf('%04d/%02d', $academic_year, ($academic_year + 1) % 100),
    ];
}

function krs_target_sks(int $semester): int
{
    // shortcut: target tetap 24 SKS karena belum ada field target, ubah saat kampus menetapkan target per semester.
    return $semester >= 1 && $semester <= 8 ? 24 : 0;
}

function krs_missing_required(PDO $pdo, string $nim, string $prodi, int $semester, string $periode): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM mata_kuliah mk
         WHERE mk.kode_prodi = ? AND mk.semester = ? AND mk.sifat = 'Wajib'
           AND NOT EXISTS (
               SELECT 1 FROM krs r JOIN kelas k ON k.id_kelas = r.id_kelas
               WHERE r.nim = ? AND k.periode = ? AND k.kode_mk = mk.kode_mk AND r.status_ambil <> 'Batal'
           )"
    );
    $stmt->execute([$prodi, $semester, $nim, $periode]);
    return (int) $stmt->fetchColumn();
}

function krs_package_label(PDO $pdo, string $nim): ?string
{
    $stmt = $pdo->prepare(
        "SELECT DISTINCT k.label FROM krs r
         JOIN kelas k ON k.id_kelas = r.id_kelas
         JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
         WHERE r.nim = ? AND r.status_ambil <> 'Batal' AND mk.semester BETWEEN 1 AND 4
           AND mk.sifat = 'Wajib'"
    );
    $stmt->execute([$nim]);
    $labels = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (count($labels) > 1) {
        throw new DomainException('Riwayat kelas paket tidak konsisten. Hubungi admin.');
    }

    return $labels[0] ?? null;
}

<?php
/** Aturan keanggotaan: kelengkapan profil dan perubahan status oleh admin. */
final class MemberService
{
    /** Kelengkapan profil (ACC-06): foto, alamat, no. HP, dan About masing-masing 25%. */
    public static function completeness(array $user, array $about): array
    {
        $items = [
            'Profile photo' => ($user['avatar'] ?? 'default.jpg') !== 'default.jpg',
            'Address'       => trim((string) ($user['alamat'] ?? '')) !== '',
            'Phone number'  => trim((string) ($user['no_hp'] ?? '')) !== '',
            'About section' => trim($about['headline'] ?? '') !== '' || trim($about['about'] ?? '') !== '',
        ];
        $done = count(array_filter($items));
        return [
            'percent' => (int) round($done / count($items) * 100),
            'missing' => array_keys(array_filter($items, fn ($v) => !$v)),
        ];
    }

    /**
     * Ubah status anggota oleh admin. Mengembalikan null bila berhasil, atau pesan error.
     * Admin tidak bisa mengubah akun admin (termasuk dirinya); persetujuan butuh email terverifikasi.
     */
    public static function changeStatus(array $admin, int $targetId, string $action): ?string
    {
        $target = UserRepository::findById($targetId);
        if (!$target) {
            return 'Member not found.';
        }
        if ($target['role'] === 'admin' || (int) $target['id'] === (int) $admin['id']) {
            return 'Administrator accounts cannot be changed here.';
        }

        switch ($action) {
            case 'approve':
                if ($target['status'] !== 'pending') {
                    return 'Only pending accounts can be approved.';
                }
                if (empty($target['email_verified_at'])) {
                    return 'This member has not verified their email yet.';
                }
                $new = 'active';
                break;
            case 'activate':
                if ($target['status'] !== 'inactive') {
                    return 'Only inactive accounts can be reactivated.';
                }
                $new = 'active';
                break;
            case 'deactivate':
                if ($target['status'] !== 'active') {
                    return 'Only active accounts can be deactivated.';
                }
                $new = 'inactive';
                break;
            default:
                return 'Unknown action.';
        }

        UserRepository::setStatus($targetId, $new);
        if ($new === 'active') {
            UserRepository::assignMemberNumber($targetId);       // MEM-01: nomor dibuat saat pertama kali aktif; tidak berubah setelahnya
            UserRepository::ensureVerifyToken($targetId);        // token QR kartu (acak; bukan nomor anggota)
            if ($action === 'approve') {
                AnnouncementRepository::notify($targetId, 'account', 'Your account has been approved.', 'member-card.php');
            }
        }
        if ($new === 'inactive') {
            SessionService::revokeAll($targetId);          // anggota nonaktif langsung keluar dari semua perangkat
        }
        LogService::log('SET_STATUS', $target['username'] . ': ' . $target['status'] . ' -> ' . $new, (int) $admin['id']);
        return null;
    }

    /**
     * Beri nomor pada akun yang sudah aktif/nonaktif tetapi belum bernomor (mis. disetujui sebelum Tahap 5).
     * Idempotent; urut tanggal bergabung. Mengembalikan jumlah akun yang diberi nomor.
     */
    public static function backfillMemberNumbers(): int
    {
        $n = 0;
        foreach (UserRepository::idsWithoutMemberNumber() as $id) {
            UserRepository::assignMemberNumber($id);
            $n++;
        }
        foreach (UserRepository::idsWithoutVerifyToken() as $id) {       // token QR untuk akun lama
            UserRepository::ensureVerifyToken($id);
        }
        return $n;
    }

    /** Pastikan anggota aktif punya nomor (dipakai halaman kartu sebagai pengaman). */
    public static function ensureMemberNumber(array $user): array
    {
        if ($user['member_number'] === null && $user['status'] === 'active') {
            UserRepository::assignMemberNumber((int) $user['id']);
            return UserRepository::findById((int) $user['id']) ?? $user;
        }
        return $user;
    }
}

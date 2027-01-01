#!/usr/bin/env python3
"""
Uji asap portal member (kriteria penerimaan bagian 10) lewat HTTP + Mailpit (+ proses PHP CLI untuk uji nomor anggota paralel).

Persiapan (lingkungan PENGEMBANGAN saja, jangan diarahkan ke database berisi data asli):
  1. Database 'adminlte_v2' diimpor: database/schema.sql dan database/seed.sql (admin: admin / Admin#12345).
  2. (opsional) composer install; PHPMailer sudah disertakan di lib/phpmailer
  3. Mailpit menyala (SMTP 1025, web/API 8025) dan .env memakai bawaan (MAIL_HOST=127.0.0.1, MAIL_PORT=1025).
  4. Aplikasi berjalan, mis.:  php -S 127.0.0.1:8080 -t public
  5. pip install requests;  (opsional: opencv-python-headless numpy untuk uji pembacaan QR);  python tests/smoke_test.py   (BASE_URL=http://localhost/adminlte/public/ bila lewat Apache)

Variabel opsional: BASE_URL, MAILPIT_API, DB_NAME, MYSQL_USER, MYSQL_PWD, MYSQL_BIN, ADMIN_USER, ADMIN_PASSWORD,
TEST_ALLOW_ENV_EDIT=1 (izinkan uji "SMTP mati" menulis .env sementara).
Skrip membuat akun berawalan 'zt', dan membersihkan akun/log/email/perangkat yang dibuatnya.
"""
import glob, os, re, secrets, subprocess, sys, time
from urllib.parse import urlparse, parse_qs, unquote
import requests

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:8080/').rstrip('/') + '/'
MP = os.environ.get('MAILPIT_API', 'http://127.0.0.1:8025/api/v1/').rstrip('/') + '/'
HOST = urlparse(BASE).hostname
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
UP = os.path.join(ROOT, 'public', 'uploads', 'profile') + os.sep
DBN = os.environ.get('DB_NAME', 'adminlte_v2')
MYSQL = [os.environ.get('MYSQL_BIN', 'mysql'), '-u', os.environ.get('MYSQL_USER', 'root'), '-N', '-e']
ADMIN_USER = os.environ.get('ADMIN_USER', 'admin')
ADMIN_PASS = os.environ.get('ADMIN_PASSWORD', 'Admin#12345')

PFX = 'zt' + secrets.token_hex(3)
PW, PW2 = 'Password123', 'PasswordBaru9'
res = []
all_emails = []


def ok(name, cond, extra=''):
    res.append((name, bool(cond)))
    print(('PASS' if cond else 'FAIL'), name, extra)


def db(sql):
    r = subprocess.run(MYSQL + [sql, DBN], capture_output=True, text=True)
    if r.returncode != 0:
        print('DB ERROR:', r.stderr.strip()); sys.exit(2)
    return r.stdout.strip()


def tok(html):
    m = re.search(r'name="csrf-token" content="([a-f0-9]+)"', html) or re.search(r'name="csrf_token" value="([a-f0-9]+)"', html)
    return m.group(1) if m else ''


def flashes(html):
    return ' | '.join(re.findall(r'alert alert-\w+[^>]*>([^<]+)<', html))


def new():
    return requests.Session()


def uid(u):
    return db(f"select id from users where username='{u}'")


def dom(s):                       # cookie manual harus bertanda domain agar tidak duplikat
    return dict(domain=HOST, path='/')


# ---------- Mailpit ----------
def mp_ids():
    return {m['ID'] for m in requests.get(MP + 'messages', params={'limit': 500}).json().get('messages', [])}


def mails_to(email):
    return requests.get(MP + 'search', params={'query': f'to:{email}', 'limit': 50}).json().get('messages', [])


def last_mail_text(email, min_count=1, timeout=5):
    end = time.time() + timeout
    while time.time() < end:
        ms = mails_to(email)
        if len(ms) >= min_count:
            return requests.get(MP + 'message/' + ms[0]['ID']).json().get('Text', '')
        time.sleep(0.2)
    return ''


def code_from(email, min_count=1):
    m = re.search(r'code is: (\d{6})', last_mail_text(email, min_count))
    return m.group(1) if m else ''


# ---------- aksi umum ----------
def mkuser(tag):
    u = PFX + tag
    all_emails.append(f'{u}@example.test')
    return dict(username=u, email=f'{u}@example.test', password=PW)


def register(s, u, **over):
    t = tok(s.get(BASE + 'register.php').text)
    d = {'csrf_token': t, 'agree': '1', 'nama_lengkap': 'Uji ' + u['username'], 'username': u['username'], 'email': u['email'],
         'password': u['password'], 'alamat': 'Jl. Uji 1', 'no_hp': '08123456789', **over}
    return s.post(BASE + 'register.php', data=d)


def submit_code(s, page, code, action='verify'):
    t = tok(s.get(BASE + page).text)
    return s.post(BASE + page, data={'csrf_token': t, 'action': action, 'code': code})


def resend(s, page):
    return submit_code(s, page, '', action='resend')


def login(s, username, pw, remember=False):
    t = tok(s.get(BASE + 'index.php').text)
    d = {'csrf_token': t, 'username': username, 'password': pw}
    if remember:
        d['remember'] = 'on'
    return s.post(BASE + 'index.php', data=d)


def approve_db(username):
    db(f"update users set status='active', email_verified_at=NOW(), joined_at=NOW() where username='{username}'")


def active_user(tag):
    """Akun aktif tanpa 2SV, dibuat lewat registrasi nyata + kode email + persetujuan di DB."""
    u = mkuser(tag); s = new()
    register(s, u); submit_code(s, 'verify-email.php', code_from(u['email']))
    approve_db(u['username'])
    return u


def in_app(html):
    return 'app-wrapper' in html


def sess_file(sid):
    cands = []
    try:
        cands.append(subprocess.run(['php', '-r', 'echo ini_get("session.save_path");'], capture_output=True, text=True).stdout.strip())
    except Exception:
        pass
    cands += ['/var/lib/php/sessions', '/tmp']
    for d in cands:
        d = d.split(';')[-1]
        f = os.path.join(d, 'sess_' + sid)
        if d and os.path.exists(f):
            return f
    return None


START = db('select NOW()')
MP_BEFORE = mp_ids()

try:
    # ====================================================================
    # A. Registrasi, verifikasi email, kode (ACC-02; AC-04..05, 20, 35..41, 45)
    # ====================================================================
    ua = mkuser('a'); s = new()
    r = register(s, ua, password='short')
    ok('AC-05 password <8 ditolak', 'at least 8' in r.text and uid(ua['username']) == '')
    r = register(s, ua, email='bukan-email')
    ok('Email tidak valid ditolak', 'valid email' in r.text and uid(ua['username']) == '')
    ok('Tautan syarat -> terms.php & tombol "Register"', 'href="terms.php"' in s.get(BASE + 'register.php').text and '>Register</button>' in s.get(BASE + 'register.php').text)
    before = len(mails_to(ua['email']))
    r = register(s, ua)
    ok('AC-20/35 registrasi -> halaman verifikasi, akun pending & email belum terverifikasi',
       'verify-email' in r.url and db(f"select concat(status,'|',email_verified_at is null,'|',role) from users where username='{ua['username']}'") == 'pending|1|member')
    code_a = code_from(ua['email'])
    ok('AC-35 kode 6 digit terkirim ke email', re.fullmatch(r'\d{6}', code_a or '') is not None, code_a)
    r = login(new(), ua['username'], ua['password'])
    ok('AC-20 akun pending/belum verifikasi belum bisa login (diarahkan ke verifikasi)', 'verify-email' in r.url and not in_app(r.text))
    ok('Duplikat username ditolak (AC-04)', 'already taken' in register(new(), ua, email='lain@example.test').text)
    ok('Duplikat email ditolak', 'already exists' in register(new(), mkuser('dupmail'), email=ua['email']).text)
    ok('AC-07 registrasi tanpa CSRF -> 403', new().post(BASE + 'register.php', data={'username': PFX + 'q'}).status_code == 403)

    # kode salah dulu, lalu benar
    r = submit_code(s, 'verify-email.php', '000000' if code_a != '000000' else '111111')
    ok('Kode salah ditolak', 'Incorrect code' in r.text)
    s2 = new(); s2.cookies.update(s.cookies)
    r = submit_code(s, 'verify-email.php', code_a)
    ok('AC-36 kode benar -> email terverifikasi, status tetap pending',
       'awaiting administrator approval' in r.text and db(f"select concat(status,'|',email_verified_at is not null) from users where username='{ua['username']}'") == 'pending|1')
    r = login(new(), ua['username'], ua['password'])
    ok('Email terverifikasi tapi belum disetujui -> belum bisa login', 'awaiting administrator approval' in r.text and not in_app(r.text))
    ok('AC-45 kode tersimpan sebagai hash HMAC, bukan kode asli',
       db(f"select count(*) from verification_codes where user_id={uid(ua['username'])} and code_hash='{code_a}'") == '0'
       and db(f"select length(code_hash) from verification_codes where user_id={uid(ua['username'])} order by id desc limit 1") == '64')

    # kedaluwarsa (AC-37)
    ub = mkuser('b'); s = new(); register(s, ub); cb = code_from(ub['email'])
    db(f"update verification_codes set expires_at = NOW() - INTERVAL 1 MINUTE where user_id={uid(ub['username'])}")
    r = submit_code(s, 'verify-email.php', cb)
    ok('AC-37 kode kedaluwarsa ditolak, tersedia kirim ulang', 'expired' in r.text and 'Send a new code' in r.text)
    db(f"update verification_codes set created_at = NOW() - INTERVAL 120 SECOND where user_id={uid(ub['username'])}")
    resend(s, 'verify-email.php'); cb2 = code_from(ub['email'], 2)
    r = submit_code(s, 'verify-email.php', cb2)
    ok('Kirim ulang setelah kedaluwarsa -> kode baru berfungsi', 'awaiting administrator approval' in r.text)

    # 5 kali salah (AC-38)
    uc = mkuser('c'); s = new(); register(s, uc); cc = code_from(uc['email'])
    wrong = '999999' if cc != '999999' else '888888'
    outs = [submit_code(s, 'verify-email.php', wrong).text for _ in range(5)]
    ok('AC-38 salah 5 kali -> kode hangus', 'Too many incorrect attempts' in outs[-1] and 'Too many' not in outs[0])
    r = submit_code(s, 'verify-email.php', cc)
    ok('AC-38 kode benar setelah hangus tetap ditolak (harus minta kode baru)', 'No valid code' in r.text and db(f"select email_verified_at is null from users where username='{uc['username']}'") == '1')

    # jeda kirim ulang (AC-39) dan kode lama tetap valid
    ud = mkuser('d'); s = new(); register(s, ud); cd = code_from(ud['email'])
    r = resend(s, 'verify-email.php')
    ok('AC-39 kirim ulang <60 dtk ditolak dengan pesan menunggu', 'Please wait' in flashes(r.text) and len(mails_to(ud['email'])) == 1)
    r = submit_code(s, 'verify-email.php', cd)
    ok('AC-39 kode lama tetap valid setelah permintaan ditolak', 'awaiting administrator approval' in r.text)

    # kirim ulang setelah 60 dtk membatalkan kode lama (AC-40)
    ue = mkuser('e'); s = new(); register(s, ue); ce = code_from(ue['email'])
    db(f"update verification_codes set created_at = NOW() - INTERVAL 61 SECOND where user_id={uid(ue['username'])}")
    resend(s, 'verify-email.php'); ce2 = code_from(ue['email'], 2)
    r = submit_code(s, 'verify-email.php', ce)
    ok('AC-40 kode lama ditolak setelah kode baru dibuat', 'Incorrect code' in r.text)
    r = submit_code(s, 'verify-email.php', ce2)
    ok('AC-40 hanya kode terbaru yang berlaku', 'awaiting administrator approval' in r.text)

    # SMTP mati (AC-46)
    envf = os.path.join(ROOT, '.env')
    if os.environ.get('TEST_ALLOW_ENV_EDIT') and not os.path.exists(envf):
        open(envf, 'w').write('MAIL_PORT=1\n')
        try:
            uf = mkuser('f'); s = new(); r = register(s, uf)
        finally:
            os.remove(envf)
        ok('AC-46 SMTP mati -> pesan ramah, tanpa detail teknis, akun tetap utuh',
           'could not send' in r.text and 'SMTP' not in r.text and 'Connection' not in r.text and uid(uf['username']) != '')
        ok('AC-46 kegagalan email tercatat di log', db("select count(*) from activity_logs where action='MAIL_FAILED'") != '0')
    else:
        print('SKIP AC-46 (set TEST_ALLOW_ENV_EDIT=1 dan pastikan tidak ada .env)')

    # ====================================================================
    # B. Admin: 2SV login, persetujuan, RBAC (ACC-01, ACC-07; AC-21, 23, 41..44)
    # ====================================================================
    adm = new(); admin_n0 = len(mails_to('admin@example.test'))
    r = login(adm, ADMIN_USER, ADMIN_PASS)
    ok('AC-42 admin: password benar -> halaman kode, belum login', 'verify-login' in r.url and not in_app(r.text))
    ok('AC-42 halaman internal sebelum kode -> diarahkan ke halaman kode', 'verify-login' in adm.get(BASE + 'dashboard.php').url)
    ok('AC-42 halaman admin sebelum kode juga tertutup', not in_app(adm.get(BASE + 'admin-members.php').text))
    code1 = code_from('admin@example.test', admin_n0 + 1)
    ok('Kode login 2SV terkirim ke email admin', re.fullmatch(r'\d{6}', code1 or '') is not None)
    adm2 = new(); login(adm2, ADMIN_USER, ADMIN_PASS)              # sesi kedua dengan kode yang sama (cooldown: kode sama masih berlaku)
    sid_before = adm.cookies.get('PHPSESSID')
    r = submit_code(adm, 'verify-login.php', '000000' if code1 != '000000' else '111111')
    ok('Kode 2SV salah ditolak, belum login', 'Incorrect code' in r.text and not in_app(adm.get('{}dashboard.php'.format(BASE)).text))
    r = submit_code(adm, 'verify-login.php', code1)
    sid_after = adm.cookies.get('PHPSESSID')
    ok('AC-43 kode benar -> dashboard, ID sesi diregenerasi', in_app(r.text) and sid_before != sid_after)
    ok('AC-43 perangkat tercatat di login_sessions', db(f"select count(*) from login_sessions where user_id={uid(ADMIN_USER)} and created_at >= '{START}'") != '0')
    r = submit_code(adm2, 'verify-login.php', code1)
    ok('AC-41 kode yang sama tidak bisa dipakai dua kali', not in_app(r.text) and ('No valid code' in r.text or 'sign in again' in r.text))

    # persetujuan lewat UI admin (AC-21)
    page = adm.get(BASE + 'admin-members.php').text
    ok('Admin melihat halaman Members', 'Registered accounts' in page and ua['username'] in page)
    ok('Menu Members tampil untuk admin', 'admin-members.php' in adm.get(BASE + 'dashboard.php').text)
    ok('Tombol Approve hanya untuk yang emailnya terverifikasi', f'value="{uid(ua["username"])}"' in page)
    def adm_act(user_id, action):
        return adm.post(BASE + 'admin-members.php', data={'csrf_token': tok(adm.get(BASE + 'admin-members.php').text), 'user_id': user_id, 'action': action}, allow_redirects=True)
    r = adm_act(uid(uc['username']), 'approve')
    ok('Approve ditolak bila email belum terverifikasi', 'not verified' in r.text and db(f"select status from users where username='{uc['username']}'") == 'pending')
    r = adm_act(uid(ua['username']), 'approve')
    ok('AC-21 admin menyetujui: status active, tanggal bergabung dan nomor MBR-YYYY-NNNN terisi, tercatat di log',
       db(f"select concat(status,'|',joined_at is not null,'|',member_number regexp '^MBR-[0-9]{{4}}-[0-9]{{4}}$') from users where username='{ua['username']}'") == 'active|1|1'
       and db(f"select count(*) from activity_logs where action='SET_STATUS' and description like '{ua['username']}:%'") == '1')
    ok('Admin tidak bisa mengubah akun admin', 'cannot be changed' in adm_act(uid(ADMIN_USER), 'deactivate').text)
    ok('AC-07 aksi admin tanpa CSRF -> 403', adm.post(BASE + 'admin-members.php', data={'user_id': uid(ub['username']), 'action': 'approve'}).status_code == 403)

    # AC-44: admin tidak bisa mematikan 2SV
    ta = tok(adm.get(BASE + 'security.php').text)
    r = adm.post(BASE + 'security.php', data={'csrf_token': ta, 'action': 'two_step', 'enable': '0', 'password_old': ADMIN_PASS}, allow_redirects=True)
    ok('AC-44 admin tidak bisa menonaktifkan 2SV', 'must keep two-step' in r.text and db(f"select two_step_enabled from users where username='{ADMIN_USER}'") == '1')
    ok('Admin tidak punya tombol hapus akun & hapus akun admin ditolak', 'Delete Account' not in adm.get(BASE + 'profile.php').text
       and 'cannot be deleted' in adm.post(BASE + 'account-delete.php', data={'csrf_token': tok(adm.get(BASE + 'profile.php').text)}, allow_redirects=True).text)

    # ====================================================================
    # C. Member biasa: RBAC, throttle, login (AC-01..03, 15, 23, SEC-14)
    # ====================================================================
    m = ua                                                          # sudah di-approve admin di atas
    s = new(); sid0 = s.get(BASE + 'index.php').cookies.get('PHPSESSID')
    r = login(s, m['username'], m['password'])
    ok('AC-01 member aktif (tanpa 2SV) login langsung ke dashboard, ID sesi diregenerasi', in_app(r.text) and s.cookies.get('PHPSESSID') != sid0)
    ok('AC-23 member membuka halaman admin -> 403', s.get(BASE + 'admin-members.php').status_code == 403)
    ok('AC-23 member mengirim aksi admin -> 403', s.post(BASE + 'admin-members.php', data={'csrf_token': tok(s.get(BASE + 'profile.php').text), 'user_id': uid(ub['username']), 'action': 'approve'}).status_code == 403)
    ok('Menu Members tidak tampil untuk member', 'admin-members.php' not in s.get(BASE + 'dashboard.php').text)
    ok('AC-15 halaman internal tanpa login -> login', all(not in_app(new().get(BASE + p).text) for p in ('dashboard.php', 'profile.php', 'about.php', 'profile-edit.php', 'security.php', 'admin-members.php')))
    ok('BUG-12/13 tanpa teks demo, lang=en', not any(x in s.get(BASE + 'dashboard.php').text for x in ('Web Developer', 'Nov. 2023', 'EssereFerrari', 'apexcharts')) and '<html lang="en">' in s.get(BASE + 'index.php').text)

    r = login(new(), m['username'], "' OR '1'='1")
    ok('AC-03 SQLi pada password ditolak', not in_app(r.text) and 'Incorrect' in r.text)
    r = login(new(), "' OR '1'='1' -- ", 'x')
    ok('AC-03 SQLi pada username ditolak', not in_app(r.text))
    cc_ = new(); cc_.cookies.set('remember_token', "' OR '1'='1", **dom(0))
    ok('AC-03 SQLi pada cookie remember_token ditolak', not in_app(cc_.get(BASE + 'dashboard.php').text))
    ok('AC-02 pesan sama: password salah vs user tidak ada',
       flashes(login(new(), m['username'], 'salah').text) == flashes(login(new(), PFX + 'tidakada', 'salah').text) != '')
    ok('AC-07 login tanpa CSRF -> 403', new().post(BASE + 'index.php', data={'username': m['username'], 'password': PW}).status_code == 403)

    # pembatasan percobaan login (SEC-14)
    um = mkuser('thr'); st = new(); register(st, um); submit_code(st, 'verify-email.php', code_from(um['email'])); approve_db(um['username'])
    for _ in range(5):
        login(new(), um['username'], 'salah-terus')
    r = login(new(), um['username'], um['password'])
    ok('SEC-14 setelah 5 gagal, login (bahkan benar) diblokir sementara', 'Too many failed attempts' in r.text and not in_app(r.text))
    ok('SEC-14 pemblokiran hanya untuk akun+IP itu (akun lain tetap bisa login)', in_app(login(new(), m['username'], m['password']).text))
    ok('Login gagal tercatat di activity_logs', int(db(f"select count(*) from activity_logs where action='LOGIN_FAILED' and description='u:{um['username']}'")) >= 5)

    # ====================================================================
    # D. Reset password (ACC-03; AC-24, 25)
    # ====================================================================
    n_unknown = len(mails_to('tidakada@example.test'))
    sx = new(); t = tok(sx.get(BASE + 'forgot-password.php').text)
    r1 = sx.post(BASE + 'forgot-password.php', data={'csrf_token': t, 'email': 'tidakada@example.test'}, allow_redirects=True)
    t = tok(sx.get(BASE + 'forgot-password.php').text)
    r2 = sx.post(BASE + 'forgot-password.php', data={'csrf_token': t, 'email': m['email']}, allow_redirects=True)
    ok('AC-25 pesan reset sama untuk email terdaftar & tidak terdaftar', flashes(r1.text) == flashes(r2.text) != '' and len(mails_to('tidakada@example.test')) == n_unknown)
    txt = last_mail_text(m['email'], 2) if len(mails_to(m['email'])) >= 2 else last_mail_text(m['email'])
    link = re.search(r'(https?://\S+reset-password\.php\?token=[a-f0-9]{64})', txt)
    ok('Email reset berisi tautan bertoken', link is not None)
    token = parse_qs(urlparse(link.group(1)).query)['token'][0] if link else ''
    ok('Token reset disimpan sebagai hash SHA-256 (bukan token asli)', db(f"select count(*) from password_resets where token_hash='{token}'") == '0'
       and db(f"select count(*) from password_resets where user_id={uid(m['username'])} and length(token_hash)=64") != '0')
    rp = new().get(BASE + 'reset-password.php?token=' + token)
    ok('Halaman reset valid & Referrer-Policy no-referrer', 'Update password' in rp.text and rp.headers.get('Referrer-Policy') == 'no-referrer')
    ok('Token acak ditolak', 'invalid or has expired' in new().get(BASE + 'reset-password.php?token=' + 'a' * 64).text)

    other = new(); login(other, m['username'], m['password'])            # sesi lain yang harus tercabut saat reset
    sr = new(); tp = tok(sr.get(BASE + 'reset-password.php?token=' + token).text)
    r = sr.post(BASE + 'reset-password.php', data={'csrf_token': tp, 'token': token, 'password': 'abc', 'password_confirm': 'abc'}, allow_redirects=True)
    ok('Reset: password lemah ditolak, token tetap berlaku', 'at least 8' in r.text and 'Update password' in r.text)
    r = sr.post(BASE + 'reset-password.php', data={'csrf_token': tp, 'token': token, 'password': PW2, 'password_confirm': 'beda12345'}, allow_redirects=True)
    ok('Reset: konfirmasi tidak cocok ditolak', 'does not match' in r.text)
    r = sr.post(BASE + 'reset-password.php', data={'csrf_token': tp, 'token': token, 'password': PW2, 'password_confirm': PW2}, allow_redirects=True)
    ok('AC-24 reset berhasil dengan token valid', 'has been updated' in r.text)
    r = sr.post(BASE + 'reset-password.php', data={'csrf_token': tok(sr.get(BASE + 'index.php').text), 'token': token, 'password': 'LainLagi123', 'password_confirm': 'LainLagi123'}, allow_redirects=True)
    ok('AC-24 token dipakai kedua kali ditolak', 'invalid or has expired' in r.text)
    ok('Reset mencabut sesi di perangkat lain', not in_app(other.get(BASE + 'dashboard.php').text))
    ok('Password lama tidak berlaku, password baru berlaku', not in_app(login(new(), m['username'], PW).text) and in_app(login(new(), m['username'], PW2).text))
    m['password'] = PW2
    # token kedaluwarsa
    sx = new(); t = tok(sx.get(BASE + 'forgot-password.php').text)
    db(f"update password_resets set created_at = NOW() - INTERVAL 2 HOUR where user_id={uid(m['username'])}")
    sx.post(BASE + 'forgot-password.php', data={'csrf_token': t, 'email': m['email']})
    txt = last_mail_text(m['email'], 3); link = re.search(r'reset-password\.php\?token=([a-f0-9]{64})', txt)
    db(f"update password_resets set expires_at = NOW() - INTERVAL 1 MINUTE where user_id={uid(m['username'])}")
    ok('AC-24 token kedaluwarsa ditolak', link and 'invalid or has expired' in new().get(BASE + 'reset-password.php?token=' + link.group(1)).text)

    # ====================================================================
    # E. Perangkat, ubah password, 2SV member, Remember Me (ACC-04, 05, 07; SEC-07; AC-26, 27)
    # ====================================================================
    d1, d2 = new(), new()
    login(d1, m['username'], m['password'], remember=True); login(d2, m['username'], m['password'], remember=True)
    ok('Dua perangkat = dua token Remember Me (selector terpisah)', db(f"select count(*) from remember_tokens where user_id={uid(m['username'])}") == '2')
    c1 = unquote(d1.cookies.get('remember_token')); sel1, val1 = c1.split(':')
    stored = db(f"select validator_hash from remember_tokens where selector='{sel1}'")
    import hashlib
    ok('SEC-07 DB hanya menyimpan hash validator', stored == hashlib.sha256(val1.encode()).hexdigest() and val1 not in stored)
    sec = d1.get(BASE + 'security.php').text
    ok('ACC-05 daftar perangkat menampilkan perangkat ini + lainnya', sec.count('<tr>') >= 3 and 'This device' in sec)

    # rotasi token
    rc = new(); rc.cookies.set('remember_token', c1, **dom(0))
    ok('Remember Me memulihkan sesi (tanpa kode, tanpa password)', in_app(rc.get(BASE + 'dashboard.php').text))
    c1b = unquote(rc.cookies.get('remember_token') or '')
    ok('Validator dirotasi setiap dipakai (selector tetap)', c1b and c1b.split(':')[0] == sel1 and c1b != c1)
    old = new(); old.cookies.set('remember_token', c1, **dom(0))
    ok('Validator lama tidak berlaku lagi', not in_app(old.get(BASE + 'dashboard.php').text))
    bad = new(); bad.cookies.set('remember_token', sel1 + ':' + 'b' * 64, **dom(0)); bad.get(BASE + 'dashboard.php')
    ok('Selector benar + validator salah -> token itu dicabut', db(f"select count(*) from remember_tokens where selector='{sel1}'") == '0')

    # cabut satu perangkat lalu semua perangkat lain (AC-27)
    n_dev0 = int(db(f"select count(*) from login_sessions where user_id={uid(m['username'])}"))
    cur = d1.get(BASE + 'security.php').text
    other_id = re.search(r'name="device_id" value="(\d+)"', cur)
    r = d1.post(BASE + 'security.php', data={'csrf_token': tok(cur), 'action': 'revoke_device', 'device_id': other_id.group(1)}, allow_redirects=True) if other_id else None
    ok('Cabut satu perangkat: baris perangkat itu terhapus, perangkat ini tetap', r is not None and 'Device signed out' in r.text
       and int(db(f"select count(*) from login_sessions where user_id={uid(m['username'])}")) == n_dev0 - 1 and in_app(d1.get(BASE + 'dashboard.php').text))
    t3 = new(); t4 = new(); login(t3, m['username'], m['password'], remember=True); login(t4, m['username'], m['password'], remember=True)
    r = d1.post(BASE + 'security.php', data={'csrf_token': tok(d1.get(BASE + 'security.php').text), 'action': 'revoke_others'}, allow_redirects=True)
    ok('AC-27 "keluar dari semua perangkat": sesi lain tidak valid', not in_app(t3.get(BASE + 'dashboard.php').text) and not in_app(t4.get(BASE + 'dashboard.php').text))
    ok('AC-27 sesi saat ini tetap valid', in_app(d1.get(BASE + 'dashboard.php').text))
    ok('AC-27 token Remember Me ikut dicabut', db(f"select count(*) from remember_tokens where user_id={uid(m['username'])}") == '0')

    # ubah password (AC-26)
    o1, o2 = new(), new(); login(o1, m['username'], m['password']); login(o2, m['username'], m['password'])
    tcp = lambda s_: tok(s_.get(BASE + 'security.php').text)
    cp = lambda s_, **k: s_.post(BASE + 'security.php', data={'csrf_token': tcp(s_), 'action': 'change_password', **k}, allow_redirects=True)
    ok('AC-13/26 ubah password tanpa password lama ditolak', 'current password is incorrect' in cp(o1, password_old='', password_new='PasswordBaru77', password_confirm='PasswordBaru77').text)
    ok('Konfirmasi password tidak cocok ditolak', 'does not match' in cp(o1, password_old=m['password'], password_new='PasswordBaru77', password_confirm='PasswordBaru78').text)
    ok('Password baru lemah ditolak', 'at least 8' in cp(o1, password_old=m['password'], password_new='abc', password_confirm='abc').text)
    r = cp(o1, password_old=m['password'], password_new='PasswordBaru77', password_confirm='PasswordBaru77')
    ok('AC-26 ubah password berhasil; sesi ini tetap, sesi lain tercabut', 'Password changed' in r.text and in_app(o1.get(BASE + 'dashboard.php').text) and not in_app(o2.get(BASE + 'dashboard.php').text))
    ok('Perangkat ini tetap tercatat setelah ID sesi dirotasi', 'This device' in o1.get(BASE + 'security.php').text)
    m['password'] = 'PasswordBaru77'
    ok('Password lama ditolak, baru diterima', not in_app(login(new(), m['username'], PW2).text) and in_app(login(new(), m['username'], m['password']).text))

    # 2SV opsional untuk member (ACC-07)
    s = new(); login(s, m['username'], m['password'])
    t2 = lambda **k: s.post(BASE + 'security.php', data={'csrf_token': tcp(s), 'action': 'two_step', **k}, allow_redirects=True)
    ok('Aktifkan 2SV butuh password saat ini', 'current password is incorrect' in t2(enable='1', password_old='salah').text and db(f"select two_step_enabled from users where username='{m['username']}'") == '0')
    ok('Member dapat mengaktifkan 2SV', 'now enabled' in t2(enable='1', password_old=m['password']).text and db(f"select two_step_enabled from users where username='{m['username']}'") == '1')
    s.post(BASE + 'logout.php', data={'csrf_token': tok(s.get(BASE + 'profile.php').text)})
    n0 = len(mails_to(m['email'])); s = new()
    r = login(s, m['username'], m['password'], remember=True)
    ok('2SV member: password benar -> diminta kode', 'verify-login' in r.url and not in_app(r.text))
    code = code_from(m['email'], n0 + 1)
    r = submit_code(s, 'verify-login.php', code)
    ok('2SV member: kode benar -> masuk', in_app(r.text))
    rt = unquote(s.cookies.get('remember_token') or '') or None
    ok('Remember Me hanya dibuat setelah login penuh (termasuk 2SV)', rt is not None and db(f"select count(*) from remember_tokens where user_id={uid(m['username'])}") == '1')
    rc = new(); rc.cookies.set('remember_token', rt, **dom(0)); n1 = len(mails_to(m['email']))
    ok('Pulih lewat Remember Me TIDAK meminta kode lagi', in_app(rc.get(BASE + 'dashboard.php').text) and len(mails_to(m['email'])) == n1)
    # cancel & kode hangus pada 2SV
    s = new(); login(s, m['username'], m['password']); r = s.post(BASE + 'verify-login.php', data={'csrf_token': tok(s.get(BASE + 'verify-login.php').text), 'action': 'cancel'}, allow_redirects=True)
    ok('Batalkan langkah 2SV -> kembali ke login, tanpa login', 'Sign in' in r.text and not in_app(s.get(BASE + 'dashboard.php').text))
    s = new(); login(s, m['username'], m['password']); wrong = '999999'
    outs = [submit_code(s, 'verify-login.php', wrong) for _ in range(5)]
    ok('2SV: 5 kode salah -> kembali ke login dan kode hangus', 'Please sign in again' in outs[-1].text and not in_app(outs[-1].text))
    # nonaktifkan 2SV lagi
    s = new(); login(s, m['username'], m['password']); submit_code(s, 'verify-login.php', code_from(m['email'], len(mails_to(m['email']))))
    ok('Member dapat menonaktifkan 2SV', 'now disabled' in s.post(BASE + 'security.php', data={'csrf_token': tcp(s), 'action': 'two_step', 'enable': '0', 'password_old': m['password']}, allow_redirects=True).text)

    # ====================================================================
    # F. Nonaktif oleh admin (AC-32), kelengkapan profil (ACC-06), regresi Tahap 2-3
    # ====================================================================
    ud_ = active_user('v'); sv = new(); login(sv, ud_['username'], ud_['password'])
    adm_act(uid(ud_['username']), 'deactivate')
    ok('AC-32 anggota dinonaktifkan: sesi aktifnya langsung tidak valid', not in_app(sv.get(BASE + 'dashboard.php').text))
    r = login(new(), ud_['username'], ud_['password'])
    ok('AC-32 anggota nonaktif tidak bisa login (pesan jelas)', 'deactivated' in r.text and not in_app(r.text))
    ok('AC-32 data tetap ada & tercatat di log', db(f"select status from users where username='{ud_['username']}'") == 'inactive' and db(f"select count(*) from activity_logs where action='SET_STATUS' and description like '{ud_['username']}: active -> inactive'") == '1')
    adm_act(uid(ud_['username']), 'activate')
    ok('Admin dapat mengaktifkan kembali anggota', in_app(login(new(), ud_['username'], ud_['password']).text))

    # kelengkapan profil
    uk = active_user('k'); s = new(); login(s, uk['username'], uk['password'])
    pct = lambda: re.search(r'Profile completeness</span><strong>(\d+)%', s.get(BASE + 'profile.php').text).group(1)
    ok('ACC-06 kelengkapan awal 50% (alamat + HP)', pct() == '50')
    ta = tok(s.get(BASE + 'about.php').text)
    s.post(BASE + 'about.php', data={'field': 'headline', 'value': 'Halo'}, headers={'X-CSRF-Token': ta})
    ok('ACC-06 isi About -> 75%', pct() == '75')
    png = subprocess.run(['convert', '-size', '20x20', 'xc:red', 'png:-'], capture_output=True).stdout
    if png:
        s.post(BASE + 'avatar-upload.php', data={'csrf_token': tok(s.get(BASE + 'profile.php').text)}, files={'avatar': ('x.png', png, 'image/png')})
        ok('ACC-06 unggah foto -> 100%', pct() == '100')

    # ---- regresi keamanan Tahap 2-3 ----
    uxs = mkuser('xs'); sxs = new()
    register(sxs, uxs, nama_lengkap='<script>alert(1)</script>', alamat='<img src=x onerror=alert(2)>')
    submit_code(sxs, 'verify-email.php', code_from(uxs['email'])); approve_db(uxs['username'])
    sx = new(); login(sx, uxs['username'], uxs['password'])
    p = sx.get(BASE + 'profile.php').text
    ok('AC-06 XSS nama/alamat tampil sebagai teks (profil+header)', '<script>alert(1)</script>' not in p and '&lt;script&gt;alert(1)&lt;/script&gt;' in p and '<img src=x' not in p)
    ok('AC-06 XSS di form edit & About ter-escape', '<img src=x' not in sx.get(BASE + 'profile-edit.php').text and '<script>alert(1)</script>' not in sx.get(BASE + 'about.php').text)
    s = new(); login(s, uk['username'], uk['password'])
    ok('AC-07 POST profile-edit/avatar/delete/logout/security/about tanpa CSRF -> 403',
       all(s.post(BASE + p_).status_code == 403 for p_ in ('profile-edit.php', 'avatar-upload.php', 'account-delete.php', 'logout.php', 'security.php', 'about.php')))
    s.get(BASE + 'logout.php'); s.get(BASE + 'account-delete.php')
    ok('AC-08 GET logout/account-delete tidak berefek', in_app(s.get(BASE + 'dashboard.php').text) and uid(uk['username']) != '')
    r = s.post(BASE + 'profile-edit.php', data={'csrf_token': tok(s.get(BASE + 'profile-edit.php').text), 'nama_lengkap': 'Nama Baru', 'alamat': 'Jl. Baru', 'no_hp': '0899-1111-2222', 'email': 'hack@x.test', 'username': 'hacker'}, allow_redirects=True)
    ok('Edit profil OK; email & username tidak bisa diubah', 'updated successfully' in r.text and db(f"select concat(nama_lengkap,'|',no_hp,'|',email) from users where username='{uk['username']}'") == f"Nama Baru|089911112222|{uk['email']}")
    r = s.post(BASE + 'profile-edit.php', data={'csrf_token': tok(s.get(BASE + 'profile-edit.php').text), 'nama_lengkap': 'x', 'alamat': 'a', 'no_hp': '123'}, allow_redirects=True)
    ok('Validasi profil: nama 1 huruf & HP pendek ditolak', 'Full name must' in r.text and 'Phone number must' in r.text)

    pt = lambda: tok(s.get(BASE + 'profile.php').text)
    r = s.post(BASE + 'avatar-upload.php', data={'csrf_token': pt()}, files={'avatar': ('shell.jpg', b'<?php echo 1; ?>', 'image/jpeg')}, allow_redirects=True)
    ok('AC-09 file PHP berekstensi .jpg ditolak', 'valid JPG' in r.text and not glob.glob(UP + '*shell*'))
    if png:
        a1 = db(f"select avatar from users where username='{uk['username']}'")
        s.post(BASE + 'avatar-upload.php', data={'csrf_token': pt()}, files={'avatar': ('y.png', png, 'image/png')})
        a2 = db(f"select avatar from users where username='{uk['username']}'")
        ok('AC-10 avatar baru menggantikan & file lama terhapus', a2 != a1 and os.path.exists(UP + a2) and (a1 == 'default.jpg' or not os.path.exists(UP + a1)))
        ok('default.jpg tidak ikut terhapus', os.path.exists(UP + 'default.jpg'))

    ta = tok(s.get(BASE + 'about.php').text)
    payload = "Baris satu\nBaris dua <b>x</b>'); DROP TABLE users;--"
    r = s.post(BASE + 'about.php', data={'field': 'about', 'value': payload}, headers={'X-CSRF-Token': ta})
    ok('AC-11 About tersimpan (JSON ok) untuk user yang benar', r.status_code == 200 and r.json().get('ok') is True and db(f"select hex(about) from user_about where user_id={uid(uk['username'])}") == payload.encode().hex().upper())
    page = s.get(BASE + 'about.php').text
    ok('AC-12 HTML ter-escape & baris baru terjaga; tabel users aman', '<b>x</b>' not in page and 'Baris satu\nBaris dua' in page and db('select count(*) from users') != '')
    ok('About: field di luar whitelist / terlalu panjang ditolak (422)', all(s.post(BASE + 'about.php', data=d, headers={'X-CSRF-Token': ta}).status_code == 422 for d in ({'field': 'phone', 'value': '1'}, {'field': 'headline', 'value': 'x' * 151})))

    sid = s.cookies.get('PHPSESSID'); f = sess_file(sid)
    if f:
        txt = open(f).read(); open(f, 'w').write(re.sub(r'last_activity\|i:\d+;', 'last_activity|i:%d;' % (int(time.time()) - 4000), txt))
        r = s.get(BASE + 'dashboard.php')
        ok('AC-16 sesi idle >30 menit -> login lagi', not in_app(r.text) and 'inactivity' in r.text)
    else:
        print('SKIP AC-16 (file sesi tidak ditemukan)')

    # akun dihapus saat sesi lain masih aktif; hapus akun menyeluruh (AC-14)
    s = new(); login(s, uk['username'], uk['password'], remember=True); gone = new(); login(gone, uk['username'], uk['password'])
    i = uid(uk['username']); av = db(f"select avatar from users where username='{uk['username']}'")
    r = s.post(BASE + 'account-delete.php', data={'csrf_token': tok(s.get(BASE + 'profile.php').text)}, allow_redirects=True)
    ok('AC-14 hapus akun: users, about, sesi, token, kode, avatar terhapus',
       uid(uk['username']) == '' and all(db(f"select count(*) from {t_} where user_id={i}") == '0' for t_ in ('user_about', 'login_sessions', 'remember_tokens', 'verification_codes'))
       and (av == 'default.jpg' or not os.path.exists(UP + av)))
    ok('Sesi dari akun yang dihapus tidak berlaku', not in_app(gone.get(BASE + 'dashboard.php').text) and not in_app(s.get(BASE + 'dashboard.php').text))
    ok('Log DELETE_ACCOUNT tercatat (user_id jadi NULL)', db(f"select count(*) from activity_logs where action='DELETE_ACCOUNT' and description='{uk['username']}' and user_id is null") == '1')

    # logout (hanya lewat Profil, POST+CSRF)
    s = new(); login(s, ud_['username'], ud_['password'], remember=True)
    ok('Logout hanya ada di Profil (tidak di dashboard/sidebar/header)', 'logout.php' not in s.get(BASE + 'dashboard.php').text and 'logout.php' in s.get(BASE + 'profile.php').text)
    s.post(BASE + 'logout.php', data={'csrf_token': tok(s.get(BASE + 'profile.php').text)})
    ok('Logout: sesi, baris perangkat & token Remember Me dihapus', not in_app(s.get(BASE + 'dashboard.php').text)
       and db(f"select count(*) from remember_tokens where user_id={uid(ud_['username'])}") == '0')
    ok('Aktivitas utama tercatat (LOGIN, LOGOUT, CODE_SENT, CHANGE_PASSWORD, RESET_PASSWORD)',
       all(int(db(f"select count(*) from activity_logs where action='{a}' and created_at >= '{START}'")) > 0 for a in ('LOGIN', 'LOGOUT', 'CODE_SENT', 'CHANGE_PASSWORD', 'RESET_PASSWORD')))

    # ====================================================================
    # G. Tahap 5 - Keanggotaan (MEM-01..06; AC-21, 22, 28, 29, 30)
    # ====================================================================
    from concurrent.futures import ThreadPoolExecutor
    import threading
    YEAR = db('select YEAR(NOW())')
    HASH = subprocess.run(['php', '-r', f'echo password_hash("{PW}", PASSWORD_DEFAULT);'], capture_output=True, text=True).stdout.strip()

    def max_seq():
        return int(db(f"select COALESCE(MAX(CAST(SUBSTRING(member_number,10) AS UNSIGNED)),0) from users where member_number like 'MBR-{YEAR}-%'"))

    def pending_verified(tag, **over):
        u = mkuser(tag); s_ = new(); register(s_, u, **over); submit_code(s_, 'verify-email.php', code_from(u['email'])); return u

    def num_of(u):
        return db(f"select ifnull(member_number,'') from users where username='{u['username']}'")

    def approve_ui(u):
        return adm_act(uid(u['username']), 'approve')

    def adm_tier(u, tier):
        return adm.post(BASE + 'admin-members.php', data={'csrf_token': tok(adm.get(BASE + 'admin-members.php').text), 'user_id': uid(u['username']), 'action': 'set_tier', 'tier': tier}, allow_redirects=True)

    def qr_decode(html):
        try:
            import numpy as np, cv2
        except ImportError:
            return None
        m = re.search(r'<svg[^>]*aria-label="QR code[^"]*"[^>]*>.*?</svg>', html, re.S)
        if not m:
            return ''
        svg = m.group(0); size = int(re.search(r'viewBox="0 0 (\d+)', svg).group(1)); d = re.search(r'<path d="([^"]+)"', svg).group(1)
        img = np.full((size, size), 255, np.uint8)
        for x, y, w in re.findall(r'M(\d+) (\d+)h(\d+)v1h-\d+z', d):
            img[int(y), int(x):int(x) + int(w)] = 0
        img = cv2.resize(img, None, fx=8, fy=8, interpolation=cv2.INTER_NEAREST)
        return cv2.QRCodeDetector().detectAndDecode(img)[0]

    # ---- MEM-01/02: nomor otomatis saat disetujui ----
    g1, g2 = pending_verified('g1'), pending_verified('g2')
    ok('MEM-01 akun pending belum bernomor', num_of(g1) == '' and num_of(g2) == '')
    adm.get(BASE + 'admin-members.php')          # membuka Members memicu pengisian nomor akun lama; selesaikan dulu sebelum menghitung base
    base = max_seq(); approve_ui(g1); approve_ui(g2)
    n1, n2 = num_of(g1), num_of(g2)
    ok('MEM-01 nomor MBR-YYYY-NNNN berurutan saat disetujui', n1 == f'MBR-{YEAR}-{base + 1:04d}' and n2 == f'MBR-{YEAR}-{base + 2:04d}', f'{n1} {n2}')
    adm_act(uid(g1['username']), 'deactivate'); adm_act(uid(g1['username']), 'activate')
    ok('MEM-01 nomor tidak berubah setelah dinonaktifkan lalu diaktifkan kembali', num_of(g1) == n1)
    ok('MEM-02 tanggal bergabung terisi saat aktivasi', db(f"select joined_at is not null from users where username='{g1['username']}'") == '1')

    # ---- AC-22: aktivasi bersamaan -> tidak ada nomor kembar ----
    N = 12
    for i in range(N):
        db(f"insert into users (username,email,password_hash,nama_lengkap,alamat,status,email_verified_at,joined_at) values ('{PFX}r{i}','{PFX}r{i}@example.test','{HASH}','Racer {i}','x','active',NOW(),NOW())")
    rids = [uid(f'{PFX}r{i}') for i in range(N)]
    base = max_seq(); start = time.time() + 2.0
    procs = [subprocess.Popen(['php', os.path.join(ROOT, 'tests', 'assign_numbers_cli.php'), str(start), i], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) for i in rids]
    outs = [p.communicate(timeout=60)[0].split() for p in procs]
    nums = [o[0] for o in outs if o]; coll = sum(int(o[1]) for o in outs if len(o) > 1)
    ok(f'AC-22 {N} proses memberi nomor pada detik yang sama: semua unik, berurutan, tanpa celah',
       len(nums) == N and len(set(nums)) == N and sorted(nums) == [f'MBR-{YEAR}-{base + k:04d}' for k in range(1, N + 1)], f'(bentrok nyata yang diselesaikan percobaan ulang: {coll})')
    print('INFO  bentrok nomor yang terjadi dan ditangani pada uji paralel CLI:', coll)

    K = 6
    for i in range(K):
        db(f"insert into users (username,email,password_hash,nama_lengkap,alamat,role,status,email_verified_at,joined_at,member_number) values ('{PFX}ad{i}','{PFX}ad{i}@example.test','{HASH}','Admin {i}','x','admin','active',NOW(),NOW(),'MBR-1999-000{i}')")
        db(f"insert into users (username,email,password_hash,nama_lengkap,alamat,status,email_verified_at) values ('{PFX}pp{i}','{PFX}pp{i}@example.test','{HASH}','Pending {i}','x','pending',NOW())")
    sessions = [new() for _ in range(K)]
    for i, a in enumerate(sessions):
        login(a, f'{PFX}ad{i}', PW)
    toks = [tok(a.get(BASE + 'admin-members.php').text) for a in sessions]      # GET dulu (memicu pengisian nomor lama) sebelum menghitung base
    base = max_seq(); barrier = threading.Barrier(K)
    def approve_race(i):
        barrier.wait()
        return sessions[i].post(BASE + 'admin-members.php', data={'csrf_token': toks[i], 'user_id': uid(f'{PFX}pp{i}'), 'action': 'approve'}).status_code
    with ThreadPoolExecutor(K) as ex:
        codes = list(ex.map(approve_race, range(K)))
    got = sorted(db(f"select member_number from users where username like '{PFX}pp%'").split())
    ok(f'AC-22 {K} admin menyetujui {K} pendaftar bersamaan lewat HTTP: nomor unik dan berurutan',
       all(c in (200, 302) for c in codes) and got == [f'MBR-{YEAR}-{base + k:04d}' for k in range(1, K + 1)], str(got))

    # ---- MEM-02/03: profil, header, tier ----
    sm = new(); login(sm, g2['username'], g2['password'])
    month = db(f"select DATE_FORMAT(joined_at,'%M %Y') from users where username='{g2['username']}'")
    ok('MEM-02 profil & header menampilkan tanggal bergabung asli', f'<dt>Member since</dt><dd>{month}</dd>' in sm.get(BASE + 'profile.php').text and f'Member since {month}' in sm.get(BASE + 'dashboard.php').text)
    ok('MEM-03 tier awal Bronze', '<dt>Tier</dt><dd>Bronze</dd>' in sm.get(BASE + 'profile.php').text)
    adm_tier(g2, 'platinum')
    ok('Tier tidak lagi bisa diatur manual', db(f"select tier from users where username='{g2['username']}'") == 'bronze')

    # ---- MEM-04 / AC-28: kartu anggota ----
    card = sm.get(BASE + 'member-card.php').text; name2 = 'Uji ' + g2['username']
    ok('AC-28 kartu menampilkan foto, nama, nomor, tier, tanggal bergabung, dan QR',
       all(x in card for x in (n2, name2, 'mc-photo', '<svg', 'Bronze member', f'Member since {month}')))
    ok('AC-28 stylesheet cetak: sembunyikan sidebar/header, ukuran kartu 85,6 x 54 mm', '@media print' in card and '.app-sidebar' in card and '--u: 1mm' in card and 'calc(85.6 * var(--u))' in card and 'calc(54 * var(--u))' in card)
    dec = qr_decode(card)
    if dec is None:
        print('SKIP pembacaan QR (pip install opencv-python-headless numpy)')
    else:
        ok('AC-28 QR dapat dibaca dan berisi URL verifikasi kartu', dec == BASE + 'verify.php?t=' + db(f"select verify_token from users where username='{g2['username']}'"), dec)
    other = sm.get(BASE + 'member-card.php?no=' + n1).text
    ok('AC-28 kartu hanya milik sendiri (parameter ?no= diabaikan)', n2 in other and n1 not in other)
    ok('AC-15 kartu & direktori tanpa login dialihkan', not in_app(new().get(BASE + 'member-card.php').text) and not in_app(new().get(BASE + 'directory.php').text))

    # ---- MEM-05 / AC-29: verifikasi publik berbasis TOKEN acak (bukan nomor anggota) ----
    tk1 = db(f"select verify_token from users where username='{g1['username']}'"); tk2 = db(f"select verify_token from users where username='{g2['username']}'")
    ok('Token verifikasi dibuat saat aktivasi: 32 heksadesimal acak, bukan nomor anggota', all(re.fullmatch(r'[a-f0-9]{32}', x or '') for x in (tk1, tk2)) and tk1 != tk2 and n2 not in tk2)
    pub = new(); r = pub.get(BASE + 'verify.php?t=' + tk2)
    ok('AC-29 verifikasi publik tanpa login: nama, status, tanggal bergabung', r.status_code == 200 and name2 in r.text and 'Valid member' in r.text and month in r.text and 'Active' in r.text)
    ok('AC-29 tanpa email, HP, alamat, foto, tier', not any(x in r.text for x in (g2['email'], '08123456789', 'Jl. Uji 1', 'uploads/profile', 'Bronze', 'Tier')))
    ok('AC-29 header: noindex, no-store, no-referrer', 'noindex' in r.headers.get('X-Robots-Tag', '') and 'no-store' in r.headers.get('Cache-Control', '') and r.headers.get('Referrer-Policy') == 'no-referrer')
    ok('AC-29 halaman publik tidak punya kolom ketik nomor/token', 'name="no"' not in r.text and 'name="t"' not in r.text and '<input' not in r.text.split('pf-main', 1)[1])
    # temuan pengguna: mengganti/menebak nomor anggota di URL tidak boleh membuka data siapa pun
    leaks = []
    for q in ('?no=' + n2, '?no=' + n1, '?t=' + n2, '?t=' + n1, '?no=MBR-' + YEAR + '-0001', '?t=' + n2.lower().replace('-', '')):
        rr = pub.get(BASE + 'verify.php' + q)
        if name2 in rr.text or 'Valid member' in rr.text or 'Uji ' + g1['username'] in rr.text:
            leaks.append(q)
    ok('AC-29 mengganti/menebak NOMOR anggota di URL tidak membuka data siapa pun', not leaks, str(leaks))
    nf = lambda q: re.search(r'role="alert">([^<]+)<', pub.get(BASE + 'verify.php' + q).text)
    unknown = nf('?t=' + 'ab' * 16); bad = nf('?t=abc'); sqli = nf("?t=' OR '1'='1")
    ok('AC-29 token tak dikenal, format salah, dan SQLi: respons sama (tidak membedakan)', unknown and bad and sqli and unknown.group(1) == bad.group(1) == sqli.group(1))
    adm_act(uid(g1['username']), 'deactivate')
    ok('AC-29 anggota nonaktif ditandai "Inactive member"', 'Inactive member' in pub.get(BASE + 'verify.php?t=' + tk1).text)
    adm_act(uid(g1['username']), 'activate')
    xv = pending_verified('xv', nama_lengkap='<b>x</b><script>alert(5)</script>'); approve_ui(xv)
    px = pub.get(BASE + 'verify.php?t=' + db(f"select verify_token from users where username='{xv['username']}'")).text
    ok('AC-29 nama berisi HTML tampil sebagai teks', '<script>alert(5)</script>' not in px and '&lt;script&gt;alert(5)&lt;/script&gt;' in px)
    # mengganti QR (token baru): QR lama langsung tidak berlaku
    ok('Ganti QR tanpa CSRF -> 403', sm.post(BASE + 'member-card.php', data={'action': 'regenerate_qr'}).status_code == 403)
    r = sm.post(BASE + 'member-card.php', data={'csrf_token': tok(sm.get(BASE + 'member-card.php').text), 'action': 'regenerate_qr'}, allow_redirects=True)
    tk2b = db(f"select verify_token from users where username='{g2['username']}'")
    ok('Ganti QR: token baru, QR lama tidak berlaku, QR baru berlaku, token orang lain tidak terpengaruh',
       'has been replaced' in r.text and tk2b != tk2 and 'Card not recognised' in pub.get(BASE + 'verify.php?t=' + tk2).text
       and 'Valid member' in pub.get(BASE + 'verify.php?t=' + tk2b).text and 'Valid member' in pub.get(BASE + 'verify.php?t=' + tk1).text)
    ok('Penggantian QR tercatat di log', db("select count(*) from activity_logs where action='QR_REGENERATED'") != '0')
    tk2 = tk2b

    # ---- MEM-06 / AC-30: direktori ----
    d1 = pending_verified('d1', nama_lengkap=f'{PFX} Dir Satu', alamat='Jl. Rahasia 12', no_hp='081200000001'); approve_ui(d1)
    d2 = pending_verified('d2', nama_lengkap=f'{PFX} Dir Dua', alamat='Jl. Terbuka 34', no_hp='081200000002'); approve_ui(d2)
    d3 = pending_verified('d3', nama_lengkap=f'{PFX} Dir Tiga'); approve_ui(d3); adm_act(uid(d3['username']), 'deactivate')
    d4 = pending_verified('d4', nama_lengkap=f'{PFX} Dir Empat')                                  # tetap pending
    page = sm.get(BASE + 'directory.php', params={'q': PFX + ' Dir'}).text
    ok('AC-30 direktori: anggota aktif tampil, nonaktif dan pending tidak', 'Dir Satu' in page and 'Dir Dua' in page and 'Dir Tiga' not in page and 'Dir Empat' not in page)
    ok('AC-30 HP/alamat disembunyikan bila pemilik tidak mengizinkan (default)', '081200000001' not in page and 'Jl. Rahasia 12' not in page and '081200000002' not in page)
    sd2 = new(); login(sd2, d2['username'], d2['password'])
    upd2 = lambda **k: sd2.post(BASE + 'profile-edit.php', data={'csrf_token': tok(sd2.get(BASE + 'profile-edit.php').text), 'nama_lengkap': f'{PFX} Dir Dua', 'alamat': 'Jl. Terbuka 34', 'no_hp': '081200000002', **k}, allow_redirects=True)
    upd2(show_phone='1')
    page = sm.get(BASE + 'directory.php', params={'q': PFX + ' Dir'}).text
    ok('AC-30 hanya HP tampil bila pemilik mengizinkan HP saja', '081200000002' in page and 'Jl. Terbuka 34' not in page)
    upd2(show_phone='1', show_address='1')
    page = sm.get(BASE + 'directory.php', params={'q': PFX + ' Dir'}).text
    ok('AC-30 HP dan alamat tampil bila keduanya diizinkan', '081200000002' in page and 'Jl. Terbuka 34' in page and '081200000001' not in page)
    ok('Pengaturan privasi tersimpan & tampil di form edit', re.search(r'id="showPhone"[^>]*checked', sd2.get(BASE + 'profile-edit.php').text) is not None and re.search(r'id="showAddress"[^>]*checked', sd2.get(BASE + 'profile-edit.php').text) is not None)
    upd2()
    ok('Mencabut izin menyembunyikan lagi data kontak', '081200000002' not in sm.get(BASE + 'directory.php', params={'q': PFX + ' Dir'}).text)
    padm = adm.get(BASE + 'directory.php', params={'q': PFX + ' Dir'}).text
    ok('Admin melihat kontak lengkap di direktori (8.1)', '081200000001' in padm and 'Jl. Rahasia 12' in padm and 'As an administrator' in padm)
    ok('Pencarian: wildcard % dan _ dianggap teks biasa', 'Dir Satu' not in sm.get(BASE + 'directory.php', params={'q': '%'}).text and 'Dir Satu' not in sm.get(BASE + 'directory.php', params={'q': '_'}).text)
    ok('Pencarian: nama berisi HTML ter-escape di direktori', '<script>alert(5)</script>' not in sm.get(BASE + 'directory.php', params={'q': 'alert(5)'}).text and '&lt;script&gt;' in sm.get(BASE + 'directory.php', params={'q': 'alert(5)'}).text)
    ok('Pencarian: SQLi pada q aman', sm.get(BASE + 'directory.php', params={'q': "' OR '1'='1' -- "}).status_code == 200)
    for i in range(25):
        db(f"insert into users (username,email,password_hash,nama_lengkap,alamat,status,email_verified_at,joined_at) values ('{PFX}pg{i:02d}','{PFX}pg{i:02d}@example.test','{HASH}','{PFX} Pg {i:02d}','x','active',NOW(),NOW())")
    p1 = sm.get(BASE + 'directory.php', params={'q': PFX + ' Pg'}).text; p2 = sm.get(BASE + 'directory.php', params={'q': PFX + ' Pg', 'page': 2}).text
    ok('Direktori: pagination 20 per halaman', p1.count('<td><code>') == 20 and p2.count('<td><code>') == 5 and 'Page 1 of 2' in p1 and 'Page 2 of 2' in p2, f'{p1.count("<td><code>")}/{p2.count("<td><code>")}')

    # ---- pengisian nomor untuk akun lama (disetujui sebelum Tahap 5) ----
    db(f"update users set member_number=NULL where username='{d1['username']}'")
    r = adm.get(BASE + 'admin-members.php')
    nb = num_of(d1)
    ok('Akun aktif tanpa nomor diberi nomor otomatis saat admin membuka Members', 'received a member number' in r.text and re.fullmatch(rf'MBR-{YEAR}-\d{{4}}', nb) is not None, nb)
    db(f"update users set member_number=NULL where username='{d1['username']}'")
    sd1 = new(); login(sd1, d1['username'], d1['password']); sd1.get(BASE + 'member-card.php')
    ok('Kartu anggota juga memberi nomor bila belum ada (pengaman)', re.fullmatch(rf'MBR-{YEAR}-\d{{4}}', num_of(d1)) is not None)
    ok('Semua nomor anggota unik', db("select count(*) - count(distinct member_number) from users where member_number is not null") == '0')

    # ---- token tidak bocor ke halaman lain ----
    dpage = sm.get(BASE + 'directory.php', params={'q': PFX}).text
    ok('Token verifikasi tidak muncul di direktori anggota maupun profil', tk1 not in dpage and tk2 not in dpage and tk2 not in sm.get(BASE + 'profile.php').text)

    # ---- pengisian token untuk akun lama ----
    db(f"update users set verify_token=NULL where username='{d1['username']}'")
    adm.get(BASE + 'admin-members.php')
    ok('Akun aktif tanpa token diberi token otomatis (akun lama)', re.fullmatch(r'[a-f0-9]{32}', db(f"select ifnull(verify_token,'') from users where username='{d1['username']}'") or '') is not None)
    ok('Semua token verifikasi unik', db("select count(*) - count(distinct verify_token) from users where verify_token is not null") == '0')

    # ---- pembatasan percobaan gagal (di akhir: memblokir IP uji untuk beberapa menit) ----
    statuses = [new().get(BASE + 'verify.php?t=' + secrets.token_hex(16)).status_code for i in range(30)]
    ok('AC-29 percobaan token gagal dibatasi per IP (429 setelah ±20 kegagalan)', 200 in statuses and 429 in statuses and statuses.index(429) >= 10, f'429 mulai dari percobaan ke-{statuses.index(429) + 1 if 429 in statuses else "-"}')
    blocked = new().get(BASE + 'verify.php?t=' + tk2)
    ok('Saat dibatasi, halaman tidak membocorkan data', 'Too many lookups' in blocked.text and name2 not in blocked.text)

    # ====================================================================
    # H. Perbaikan UI pasca Tahap 5: kartu responsif + cetak portrait, desain ulang form
    # ====================================================================
    ok('Aset form tersedia (portal-forms.css, forms.js)', all(new().get(BASE + f).status_code == 200 for f in ('css/portal-forms.css', 'js/forms.js')))
    reg_html = new().get(BASE + 'register.php').text
    ok('Register: panel merek + dua kolom + tombol tampil password + indikator kekuatan',
       all(x in reg_html for x in ('pf-aside', 'col-sm-6', 'data-toggle-password="registerPassword"', 'data-strength-for="registerPassword"', 'css/portal-forms.css', 'js/forms.js')))
    ok('Register: semua field tetap ada dan bernama sama', all(f'name="{n}"' in reg_html for n in ('nama_lengkap', 'no_hp', 'alamat', 'username', 'email', 'password', 'agree')))
    sp = new(); login(sp, ud_['username'], ud_['password'])
    ed_html = sp.get(BASE + 'profile-edit.php').text
    ok('Edit Profile: bagian pribadi/akun/privasi, saklar, username & email read-only',
       all(x in ed_html for x in ('Personal information', 'Directory privacy', 'form-switch', 'pf-head')) and re.search(r'id="editUsername"[^>]*readonly', ed_html) and re.search(r'id="editEmail"[^>]*readonly', ed_html))
    cs = sp.get(BASE + 'member-card.php').text
    ok('Kartu: ukuran menyusut di layar sempit (ponsel) dan aturan cetak tidak bergantung layout (portrait/landscape)',
       'min(1.6mm, calc((100vw' in cs and 'body * { visibility: hidden !important; }' in cs and '.sidebar-overlay' in cs and 'bg-body-tertiary' in cs and 'position: fixed' in cs)

    # ---------- Tahap 6: dashboard, kelola anggota, CSV, activity log ----------
    ad = new(); login(ad, ADMIN_USER, ADMIN_PASS)
    if not in_app(ad.get(BASE + 'dashboard.php').text):
        submit_code(ad, 'verify-login.php', code_from(db(f"select email from users where username='{ADMIN_USER}'")))
    t6 = active_user('t6'); mm = new(); login(mm, t6['username'], t6['password'])
    total = db("select count(*) from users where role='member'")
    d = ad.get(BASE + 'dashboard.php').text
    ok('AC-31 dashboard admin: total anggota dan grafik', f'<h3>{total}</h3>' in d and 'id="growth"' in d)
    ok('Dashboard member: ringkasan pribadi tanpa statistik admin', 'Profile completeness' in mm.get(BASE + 'dashboard.php').text and 'Total members' not in mm.get(BASE + 'dashboard.php').text)
    f = ad.get(BASE + 'admin-members.php', params={'q': t6['username']}).text
    ok('ADM-02 pencarian', '1 account<' in f.replace('\r', '').replace('\n', '<') or t6['username'] in f)
    ok('ADM-02 filter tanpa hasil', 'No accounts match' in ad.get(BASE + 'admin-members.php?q=tidakadazzz').text)
    c = ad.get(BASE + 'admin-members.php', params={'q': t6['username'], 'export': 'csv'})
    rows = c.content.decode('utf-8-sig').strip().splitlines()
    ok('AC-33 CSV sesuai filter, tanpa password/token', 'text/csv' in c.headers['Content-Type'] and len(rows) == 2 and not re.search('password|hash|token', rows[0]))
    db(f"update users set nama_lengkap='=1+1' where username='{t6['username']}'")
    ok('CSV: formula dinetralkan', "'=1+1" in ad.get(BASE + 'admin-members.php', params={'q': t6['username'], 'export': 'csv'}).text)
    ok('Member ditolak: CSV dan activity log (403)', mm.get(BASE + 'admin-members.php?export=csv').status_code == 403 and mm.get(BASE + 'admin-activity.php').status_code == 403)
    lg = ad.get(BASE + 'admin-activity.php?action=EXPORT_MEMBERS')
    ok('ADM-03 activity log tampil dan terfilter', lg.status_code == 200 and '<code>EXPORT_MEMBERS</code>' in lg.text and '<code>LOGIN</code>' not in lg.text)
    ok('Jalur lama verify.php?no= tidak menampilkan data', t6['username'] not in new().get(BASE + 'verify.php?no=MBR-2026-0001').text and 'Valid member' not in new().get(BASE + 'verify.php?no=MBR-2026-0001').text)

    # ---------- Tahap 7: pengumuman & notifikasi ----------
    title = PFX + ' <b>info</b>'
    def post_ann(s, **d):
        return s.post(BASE + 'announcements.php', data={'csrf_token': tok(s.get(BASE + 'profile.php').text), **d})
    ok('Member tidak bisa membuat pengumuman (403)', post_ann(mm, action='save', title='x', body='y').status_code == 403)
    post_ann(ad, action='save', title=title, body='baris1\nbaris2')
    aid = db(f"select max(id) from announcements")
    lst = mm.get(BASE + 'announcements.php').text
    ok('AC-34 penanda belum dibaca, judul di-escape', 'Unread' in lst and '&lt;b&gt;info' in lst and '<b>info' not in lst)
    nid = db(f"select n.id from notifications n join users u on u.id=n.user_id where u.username='{t6['username']}' and n.link='announcements.php?id={aid}'")
    ok('INT-02 notifikasi dibuat', nid != '' and '1 unread' in lst)
    ok('Notifikasi orang lain tidak bisa dibuka', ad.get(BASE + 'notifications.php?open=' + nid).url.endswith('notifications.php'))
    mm.get(BASE + 'notifications.php?open=' + nid)
    after = mm.get(BASE + 'announcements.php').text
    ok('AC-34 penanda hilang setelah dibuka', 'Unread' not in after and '0 unread' in after)
    post_ann(ad, action='toggle', id=aid)
    ok('Pengumuman disembunyikan tidak terlihat member', 'not available' in mm.get(BASE + 'announcements.php?id=' + aid).text)
    db(f"delete from announcements where id={aid}")

    # ---------- Tahap 7: agenda & tiket ----------
    def post(s, page, **d):
        return s.post(BASE + page, data={'csrf_token': tok(s.get(BASE + 'profile.php').text), **d})
    t7 = active_user('t7'); m2 = new(); login(m2, t7['username'], t7['password'])
    ev = dict(action='save', title=PFX + 'acara', location='Aula', description='d', starts_at='2099-01-01T09:00', quota='1')
    ok('Member tidak bisa membuat acara (403)', post(mm, 'events.php', **ev).status_code == 403)
    post(ad, 'events.php', **ev)
    eid = db(f"select id from events where title='{PFX}acara'")
    post(mm, 'events.php', action='register', id=eid)
    r = post(m2, 'events.php', action='register', id=eid)
    ok('INT-03 kuota tidak terlampaui', 'full' in r.text and db(f"select count(*) from event_registrations where event_id={eid}") == '1')
    uid6 = uid(t6['username'])
    post(ad, 'events.php', action='attend', id=eid, user_id=uid6, attended='1')
    ok('Kehadiran ditolak sebelum acara dimulai', db(f"select status from event_registrations where event_id={eid}") == 'registered')
    db(f"update events set starts_at=NOW() - INTERVAL 1 HOUR where id={eid}")
    post(ad, 'events.php', action='attend', id=eid, user_id=uid6, attended='1')
    ok('INT-03 kehadiran tercatat', db(f"select status from event_registrations where event_id={eid}") == 'attended')
    post(mm, 'tickets.php', action='create', subject=PFX + ' <i>tanya</i>', body='halo')
    tid = db(f"select id from support_tickets where user_id={uid6}")
    st = lambda: db(f"select status from support_tickets where id={tid}")
    ok('INT-04 tiket dibuat, subjek di-escape', st() == 'open' and '<i>tanya' not in mm.get(BASE + 'tickets.php').text)
    ok('Member lain tidak bisa melihat/membalas tiket', 'not available' in m2.get(BASE + 'tickets.php?id=' + tid).text and post(m2, 'tickets.php', action='reply', id=tid, body='x').status_code == 403)
    post(ad, 'tickets.php', action='reply', id=tid, body='jawaban')
    ok('INT-04 balasan admin: answered + notifikasi', st() == 'answered' and db(f"select count(*) from notifications where user_id={uid6} and type='ticket'") == '1')
    post(mm, 'tickets.php', action='close', id=tid)
    post(mm, 'tickets.php', action='reply', id=tid, body='lagi')
    ok('Tiket tertutup tidak menerima balasan', st() == 'closed' and db(f"select count(*) from ticket_replies where ticket_id={tid}") == '2')
    db(f"delete from events where id={eid}")

    # ---------- Chat antar member ----------
    ma, mb = uid(t6['username']), uid(t7['username'])
    def room(s, c, **d):
        return s.post(BASE + f'chat-room.php?c={c}', data={'csrf_token': tok(s.get(BASE + 'profile.php').text), **d})
    r = post(mm, 'chat.php', action='direct', user_id=mb)
    ok('Chat ditolak bila penerima belum mengizinkan', 'not accepting' in r.text)
    post(m2, 'chat.php', action='allow', allow='1'); post(mm, 'chat.php', action='allow', allow='1')
    r = post(mm, 'chat.php', action='direct', user_id=mb)
    cid = r.url.split('c=')[-1]
    ok('Chat 1-ke-1 terbuka', 'chat-room.php' in r.url)
    room(mm, cid, action='send', body='<script>x</script> halo')
    h = m2.get(BASE + f'chat-room.php?c={cid}').text
    ok('Pesan sampai dan di-escape', '&lt;script&gt;x&lt;/script&gt; halo' in h and '<script>x</script>' not in h)
    mid = db(f"select max(id) from messages where conversation_id={cid}")
    ok('Orang luar ditolak, termasuk polling (403)', ad.get(BASE + f'chat-room.php?c={cid}').status_code == 403 and ad.get(BASE + f'chat-room.php?c={cid}&poll=1').status_code == 403)
    ok('Polling mengembalikan JSON', m2.get(BASE + f'chat-room.php?c={cid}&poll=1').json()['messages'] is not None)
    room(m2, cid, action='delete', message_id=mid)
    ok('Pesan orang lain tidak bisa dihapus', db(f"select deleted_at is null from messages where id={mid}") == '1')
    room(m2, cid, action='report', message_id=mid, reason='tes')
    room(mm, cid, action='delete', message_id=mid)
    ok('Bukti laporan tersimpan setelah pengirim menghapus', 'halo' in ad.get(BASE + 'chat-reports.php').text and 'halo' not in m2.get(BASE + f'chat-room.php?c={cid}').text)
    rid = db(f"select id from message_reports where message_id={mid}")
    post(ad, 'chat-reports.php', action='remove', id=rid)
    ok('Admin menghapus pesan terlapor', db(f"select body from messages where id={mid}") == '')
    room(m2, cid, action='block', user_id=ma)
    r = room(mm, cid, action='send', body='lagi', ajax='1')
    ok('Blokir menghentikan pengiriman', r.json()['error'] is not None)
    post(m2, 'chat.php', action='unblock', user_id=ma)
    errs = [room(mm, cid, action='send', body=f'n{i}', ajax='1').json()['error'] for i in range(21)]
    ok('Batas 20 pesan per menit', errs[-1] is not None and errs[0] is None)
    r = mm.post(BASE + 'chat.php', data={'csrf_token': tok(mm.get(BASE + 'profile.php').text), 'action': 'group', 'name': PFX + 'grup', 'members[]': [mb]})
    gid = r.url.split('c=')[-1]
    ok('Grup dibuat dengan 2 anggota', db(f"select count(*) from conversation_members where conversation_id={gid}") == '2')
    room(mm, gid, action='leave')
    ok('Pemilik keluar: kepemilikan pindah, akses hilang', db(f"select owner_id from conversations where id={gid}") == str(mb) and mm.get(BASE + f'chat-room.php?c={gid}').status_code == 403)
    db(f"delete from conversations where id in ({cid},{gid})")

    # ---------- XP, tier, reaksi, gambar ----------
    t8 = active_user('t8'); t9 = active_user('t9'); x = new(); login(x, t8['username'], t8['password']); y = new(); login(y, t9['username'], t9['password'])
    i8, i9 = uid(t8['username']), uid(t9['username'])
    post(x, 'chat.php', action='allow', allow='1'); post(y, 'chat.php', action='allow', allow='1')
    c = post(x, 'chat.php', action='direct', user_id=i9).url.split('c=')[-1]
    tk = lambda s: tok(s.get(BASE + 'profile.php').text)
    def say(s, **kw):
        files = kw.pop('files', None)
        return s.post(BASE + f'chat-room.php?c={c}', data={'csrf_token': tk(s), 'action': 'send', 'ajax': '1', **kw}, files=files).json()['error']
    xp = lambda: db(f"select xp from user_xp where user_id={i8}")
    say(x, body='a'); say(x, body='b')
    ok('XP: maksimal 1 per menit', xp() == '1')
    db(f"update user_xp set last_award=NOW()-INTERVAL 2 MINUTE, today_xp=50 where user_id={i8}"); say(x, body='c')
    ok('XP: maksimal 50 per hari', xp() == '1')
    db(f"update user_xp set xp=99, today_xp=0, last_award=NULL where user_id={i8}"); say(x, body='d')
    ok('Tier naik ke Silver pada 100 XP', db(f"select tier from users where id={i8}") == 'silver')
    mid = db(f"select max(id) from messages where conversation_id={c}")
    react = lambda s: s.post(BASE + f'chat-room.php?c={c}', data={'csrf_token': tk(s), 'action': 'react', 'message_id': mid, 'emoji': 'like'})
    nr = lambda: db(f"select count(*) from message_reactions where message_id={mid}")
    react(y); ok('Bronze tidak bisa bereaksi', nr() == '0')
    react(x); ok('Silver bisa bereaksi', nr() == '1')
    react(x); ok('Reaksi yang sama dibatalkan', nr() == '0')
    import base64
    png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
    ok('Gambar ditolak sebelum Gold', 'Gold' in say(x, body='', files={'image': ('a.png', png, 'image/png')}))
    db(f"update users set tier='gold' where id={i8}")
    ok('File bukan gambar ditolak', say(x, body='', files={'image': ('a.png', b'<?php echo 1;', 'image/png')}) is not None)
    ok('Gold bisa mengirim gambar', say(x, body='', files={'image': ('a.png', png, 'image/png')}) is None)
    img = db(f"select max(id) from messages where conversation_id={c} and image is not null")
    ok('Gambar hanya untuk anggota percakapan', y.get(BASE + 'chat-image.php?id=' + img).headers['Content-Type'] == 'image/png' and mm.get(BASE + 'chat-image.php?id=' + img).status_code == 403)
    poll = y.get(BASE + f'chat-room.php?c={c}&poll=1').json()
    ok('Polling mengirim gelembung lengkap dengan tombol Report', any('Report' in m['html'] for m in poll['messages']))
    x.post(BASE + f'chat-room.php?c={c}', data={'csrf_token': tk(x), 'action': 'delete', 'message_id': img})
    ok('Gambar pesan terhapus tidak bisa dibuka', y.get(BASE + 'chat-image.php?id=' + img).status_code == 403)
    db(f"delete from conversations where id={c}")

finally:
    # ---------- pembersihan: hanya data yang dibuat uji ini ----------
    try:
        ids = db(f"select id from users where username like '{PFX}%'").split()
        for av in db(f"select avatar from users where username like '{PFX}%' and avatar<>'default.jpg'").splitlines():
            if re.match(r'^avatar_\w+\.\w+$', av) and os.path.exists(UP + av):
                os.remove(UP + av)
        db(f"delete from users where username like '{PFX}%'")
        db(f"delete from activity_logs where created_at >= '{START}'")
        db(f"delete from login_sessions where created_at >= '{START}'")
        db(f"delete from verification_codes where created_at >= '{START}'")
        db(f"delete from password_resets where created_at >= '{START}'")
        new_ids = list(mp_ids() - MP_BEFORE)
        if new_ids:
            requests.delete(MP + 'messages', json={'IDs': new_ids})
    except Exception as ex:
        print('Pembersihan sebagian gagal:', ex)

print()
passed = sum(1 for _, c in res if c)
print(passed, '/', len(res), 'lulus')
sys.exit(0 if passed == len(res) else 1)

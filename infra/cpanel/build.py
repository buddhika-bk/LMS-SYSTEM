"""Build the cPanel packages in deploy/<time>/ (git-ignored: they hold the live settings and database).

    python infra/cpanel/build.py https://your-domain            first deployment: all zips
    python infra/cpanel/build.py https://your-domain --update   later updates: code only, never the database or settings

Run "npm.cmd run build" in apps/web first. Needs composer and php on the PATH.
"""
import base64, datetime, os, pathlib, re, secrets, shutil, sqlite3, subprocess, sys, zipfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
API, WEB, HERE = ROOT / 'apps/api', ROOT / 'apps/web/dist', pathlib.Path(__file__).parent
url = sys.argv[1].rstrip('/')
update = '--update' in sys.argv
assert re.fullmatch(r'https://[a-z0-9.-]+', url), 'Give the full address, for example https://mathsfirst.lk'
out = ROOT / 'deploy' / datetime.datetime.now().strftime('%Y%m%d-%H%M%S')
app = out / 'work/lms'
LIMIT = 8_500_000  # bytes per zip, so any upload form accepts it


def skip(folder, names):
    rel = pathlib.Path(folder).relative_to(API).as_posix()
    if rel == 'database':
        return [n for n in names if '.sqlite' in n]
    if rel in ('bootstrap/cache', 'storage/logs') or rel.startswith('storage/framework/'):
        return [n for n in names if (API / rel / n).is_file() and n != '.gitignore']
    return []


def make_zips(name, base, files):
    """Split into parts by size; forward slashes and Unix permissions so Linux extracts them correctly."""
    parts, size, z = [], LIMIT, None
    for f in sorted(files):
        if z is None or size > LIMIT:
            if z: z.close()
            parts.append(out / f'{name}-{len(parts) + 1}.zip'); size = 0
            z = zipfile.ZipFile(parts[-1], 'w', zipfile.ZIP_DEFLATED, compresslevel=9)
        info = zipfile.ZipInfo(f.relative_to(base).as_posix(), (2026, 1, 1, 0, 0, 0))
        info.create_system, info.compress_type = 3, zipfile.ZIP_DEFLATED
        info.external_attr = (0o100600 if f.name in ('.env', 'database.sqlite') else 0o100644) << 16
        z.writestr(info, f.read_bytes()); size += z.getinfo(info.filename).compress_size + 2 * len(info.filename) + 100
    z.close()
    return parts


for d in ('app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes'):
    shutil.copytree(API / d, app / d, ignore=skip)
for f in ('artisan', 'composer.json', 'composer.lock'):
    shutil.copy(API / f, app / f)
subprocess.run('composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts --quiet', cwd=app, shell=True, check=True)
# Descriptions of every Amazon service (70 MB) are left out: files are stored on the hosting disk, not on S3.
aws = app / 'vendor/aws/aws-sdk-php/src/data'
code = [f for f in app.rglob('*') if f.is_file() and aws not in f.parents]

site = out / 'work/site'
shutil.copytree(WEB, site)
assert not any(b'MathpathDemo' in f.read_bytes() for f in site.rglob('*.js')), 'The demo password is in the web build.'
shutil.copy(HERE / 'index.php', site / 'index.php')
shutil.copy(HERE / 'htaccess', site / '.htaccess')
(site / '.user.ini').write_text('upload_max_filesize = 25M\npost_max_size = 30M\nmemory_limit = 256M\nmax_execution_time = 180\n')

make_zips('1-lms-code', app.parent, code)
make_zips('3-website', site, [f for f in site.rglob('*') if f.is_file()])

if not update:
    shutil.copytree(API / 'storage', app / 'storage', ignore=skip)
    env = (API / '.env').read_text(encoding='utf-8')
    live = {'APP_ENV': 'production', 'APP_DEBUG': 'false', 'APP_URL': url, 'LOG_LEVEL': 'warning', 'SESSION_SECURE_COOKIE': 'true',
            'APP_KEY': 'base64:' + base64.b64encode(secrets.token_bytes(32)).decode()}
    for key, value in live.items():
        env, n = re.subn(rf'(?m)^{key}=.*$', lambda _: f'{key}={value}', env)
        if not n: env += f'\n{key}={value}\n'
    (app / '.env').write_text(env, encoding='utf-8', newline='\n')

    db = app / 'database/database.sqlite'
    src = sqlite3.connect(f'file:{(API / "database/database.sqlite").as_posix()}?mode=ro', uri=True)
    c = sqlite3.connect(db); src.backup(c); src.close()
    notes = [f'mathsfirst.lk live site: {url}', 'Keep this file private. It is not uploaded.', '']
    for (email,) in c.execute("select email from users where email like '%@demo.mathpath.lk' order by role").fetchall():
        word = '-'.join(secrets.token_hex(2) for _ in range(4))
        hashed = subprocess.run(['php', '-r', 'echo "<".password_hash(getenv("PW"), PASSWORD_BCRYPT, ["cost"=>12]).">";'], env={**os.environ, 'PW': word},
                                capture_output=True, text=True).stdout
        c.execute('update users set password=?, remember_token=null where email=?', (re.search(r'<(\$2y\$[^>]+)>', hashed)[1], email))
        notes.append(f'{email:32} {word}')
    for table in ('sessions', 'cache', 'cache_locks', 'password_reset_tokens'):
        c.execute(f'delete from {table}')
    c.commit()
    subprocess.run('php artisan migrate --force --no-interaction', cwd=app, shell=True, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                   env={**os.environ, 'DB_CONNECTION': 'sqlite', 'DB_DATABASE': str(db)})
    c.execute('vacuum'); c.close()
    data = [f for f in (app / 'storage').rglob('*') if f.is_file() and f.suffix != '.log'] + [app / '.env', db]
    make_zips('2-lms-data', app.parent, data)
    (out / 'LOGIN-DETAILS.txt').write_text('\n'.join(notes) + '\n', encoding='utf-8')

for f in sorted(out.iterdir()):
    if f.is_file(): print(f'{f.name:24} {f.stat().st_size / 1e6:6.1f} MB')
print(out)

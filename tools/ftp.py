#!/usr/bin/env python3
"""JN-ClaudeCode FTP helper. Credentials read from tools/ftp.json (gitignored)."""
import ftplib, os, sys, json, stat, posixpath

HERE = os.path.dirname(os.path.abspath(__file__))

def load_cfg():
    with open(os.path.join(HERE, "ftp.json"), encoding="utf-8") as f:
        return json.load(f)

def connect():
    cfg = load_cfg()
    f = ftplib.FTP(cfg["host"], timeout=cfg.get("timeout", 30))
    f.login(cfg["user"], cfg["passwd"])
    f.encoding = "utf-8"
    return f

def try_list(f, path):
    """Try passive then active listing; return lines."""
    try:
        f.set_pasv(True)
        return f.nlist(path or "/")
    except ftplib.all_errors:
        f.set_pasv(False)
        return f.nlist(path or "/")

def ensure_dirs(f, remotedir):
    parts = [p for p in remotedir.split("/") if p]
    cur = ""
    for p in parts:
        cur = cur + "/" + p
        try:
            f.cwd(cur)
        except ftplib.error_perm:
            f.mkd(cur)
            f.cwd(cur)

def upload_dir(f, localdir, remotedir):
    ensure_dirs(f, remotedir)
    n = 0
    for root, dirs, files in os.walk(localdir):
        rel = os.path.relpath(root, localdir)
        rdir = remotedir if rel == "." else posixpath.join(remotedir, rel.replace(os.sep, "/"))
        ensure_dirs(f, rdir)
        for name in files:
            lp = os.path.join(root, name)
            rp = posixpath.join(rdir, name)
            with open(lp, "rb") as fh:
                f.storbinary("STOR " + rp, fh)
            n += 1
            print("PUT", rp)
    return n

def main():
    cmd = sys.argv[1]
    f = connect()
    if cmd == "ls":
        path = sys.argv[2] if len(sys.argv) > 2 else "/"
        for line in sorted(try_list(f, path)):
            print(line)
    elif cmd == "cwd":
        print(f.pwd())
    elif cmd == "mkdir":
        ensure_dirs(f, sys.argv[2])
        print("OK", f.pwd())
    elif cmd == "put":
        local, remote = sys.argv[2], sys.argv[3]
        ensure_dirs(f, posixpath.dirname(remote) or "/")
        with open(local, "rb") as fh:
            f.storbinary("STOR " + remote, fh)
        print("PUT", remote)
    elif cmd == "putdir":
        n = upload_dir(f, sys.argv[2], sys.argv[3])
        print("UPLOADED", n, "files")
    elif cmd == "get":
        local, remote = sys.argv[2], sys.argv[3]
        with open(local, "wb") as fh:
            f.retrbinary("RETR " + remote, fh.write)
        print("GET", remote)
    elif cmd == "rm":
        try:
            f.delete(sys.argv[2]); print("RM", sys.argv[2])
        except ftplib.error_perm as e:
            print("RM-FAIL", e)
    elif cmd == "rmdir":
        def rmrf(p):
            f.cwd(p)
            for name in f.nlst():
                full = posixpath.join(p, name)
                try:
                    f.cwd(full); rmrf(full); f.cwd(p); f.rmd(full)
                except ftplib.error_perm:
                    f.delete(full)
            f.cwd(p)
        rmrf(sys.argv[2]); print("RMDIRS", sys.argv[2])
    else:
        print("unknown cmd"); sys.exit(1)
    f.quit()

if __name__ == "__main__":
    main()

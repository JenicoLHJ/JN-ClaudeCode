#!/usr/bin/env python3
"""JN-ClaudeCode FTP helper.

Credentials live in tools/ftp.json (gitignored).
Optional "iface" key binds all sockets to a physical interface
(IP_BOUND_IF), which bypasses local VPN tools that transparently
proxy TCP and break FTP data channels.
"""
import ftplib, os, sys, json, posixpath, socket, struct

HERE = os.path.dirname(os.path.abspath(__file__))
_IFACE = None
_ORIG_CREATE = socket.create_connection


def _bound_create_connection(address, timeout=None, source_address=None):
    if not _IFACE:
        return _ORIG_CREATE(address, timeout, source_address)
    host, port = address
    s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    if timeout is not None:
        s.settimeout(timeout)
    s.setsockopt(socket.IPPROTO_IP, 25, struct.pack("I", socket.if_nametoindex(_IFACE)))
    try:
        s.connect((host, port))
    except Exception:
        s.close()
        raise
    return s


def load_cfg():
    with open(os.path.join(HERE, "ftp.json"), encoding="utf-8") as f:
        return json.load(f)


def connect():
    global _IFACE
    cfg = load_cfg()
    _IFACE = cfg.get("iface") or None
    socket.create_connection = _bound_create_connection if _IFACE else _ORIG_CREATE
    f = ftplib.FTP(cfg["host"], timeout=cfg.get("timeout", 30))
    f.login(cfg["user"], cfg["passwd"])
    f.encoding = "utf-8"
    try:
        f.trust_server_pasv_ipv4_address = False  # always use the control host (public IP)
    except Exception:
        pass
    return f


def try_list(f, path):
    try:
        f.set_pasv(True)
        return f.nlst(path or "/")
    except ftplib.all_errors:
        f.set_pasv(False)
        return f.nlst(path or "/")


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
        for name in sorted(files):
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
    else:
        print("unknown cmd"); sys.exit(1)
    f.quit()


if __name__ == "__main__":
    main()

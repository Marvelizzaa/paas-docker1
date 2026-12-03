#!/bin/sh
set -eu

: "${FTP_PENGELOLA_PASS:?FTP_PENGELOLA_PASS belum diisi}"
: "${FTP_KARYAWAN_PASS:?FTP_KARYAWAN_PASS belum diisi}"

echo "pengelola:${FTP_PENGELOLA_PASS}" | chpasswd
echo "karyawan:${FTP_KARYAWAN_PASS}" | chpasswd

mkdir -p /srv/laporan
chown pengelola:pengelola /srv/laporan
chmod 755 /srv/laporan

sed -i '/^pasv_address=/d' /etc/vsftpd.conf
if [ -n "${FTP_PASV_ADDRESS:-}" ]; then
    echo "pasv_address=${FTP_PASV_ADDRESS}" >> /etc/vsftpd.conf
fi

# Log vsftpd ditampilkan di `docker compose logs ftp`
touch /var/log/vsftpd.log
tail -F /var/log/vsftpd.log &

exec vsftpd /etc/vsftpd.conf


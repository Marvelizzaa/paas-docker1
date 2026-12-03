FROM debian:12-slim

RUN apt-get update \
 && apt-get install -y --no-install-recommends vsftpd \
 && rm -rf /var/lib/apt/lists/* \
 && mkdir -p /var/run/vsftpd/empty /srv/laporan /etc/vsftpd/users \
 && useradd -M -u 2001 -d /srv/laporan -s /usr/sbin/nologin pengelola \
 && useradd -M -u 2002 -d /srv/laporan -s /usr/sbin/nologin karyawan \
 && echo /usr/sbin/nologin >> /etc/shells \
 && echo "write_enable=NO" > /etc/vsftpd/users/karyawan

COPY vsftpd.conf /etc/vsftpd.conf
COPY entrypoint.sh /entrypoint.sh
RUN sed -i 's/\r$//' /entrypoint.sh && chmod +x /entrypoint.sh

EXPOSE 21 21000-21010
ENTRYPOINT ["/entrypoint.sh"]


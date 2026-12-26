FROM esoftplay/nginx-php:php85

RUN mkdir -p /var/www/html/master
WORKDIR /var/www/html/master

# Add auto_prepend_file.php
RUN rm -f /etc/auto_prepend_file.php
COPY includes/system/docker/auto_prepend_file.php /etc/auto_prepend_file.php

# Build Website
COPY . /var/www/html/master
RUN cd /var/www/html/master && git remote set-url origin https://github.com/esoftplay/master.git
RUN rm -f /etc/nginx/conf.d/default.conf
COPY includes/system/docker/sites.conf /etc/nginx/conf.d/default.conf
COPY includes/system/docker/bashrc  /etc/bash/bashrc
RUN cat <<'EOF' >> /etc/supervisord.conf

[program:esoftplay]
command=/bin/bash -c 'cd /var/www/html/master && git pull'
autostart=true
autorestart=false
startsecs=0
startretries=0
priority=15
stdout_logfile=/dev/stdout
stdout_logfile_maxbytes=0
stderr_logfile=/dev/stderr
stderr_logfile_maxbytes=0
EOF

# Prepare framework
RUN chmod -R 777 images
RUN rm -rf images/cache
RUN rm -f /usr/bin/edit && \
    mv includes/system/docker/rsub /usr/bin/edit && \
    chmod +x /usr/bin/edit
RUN if [ -f /var/www/html/master/modules/images/composer.lock ]; then \
      composer --working-dir=/var/www/html/master/modules/images install --no-interaction --no-dev --prefer-dist; \
    else \
      composer --working-dir=/var/www/html/master/modules/images update --no-interaction --no-dev --prefer-dist; \
    fi


# RUN esoftplay async
RUN cat <<'EOF' >> /etc/supervisord.conf

[program:esoftplay_async]
command=/bin/sh -c 'mkdir -p /opt && touch /opt/async.log && chmod 777 /opt/async.log && exec /bin/bash /var/www/html/master/includes/system/docker/esoftplay_worker'
autostart=true
autorestart=true
stdout_logfile=/dev/stdout
stdout_logfile_maxbytes=0
stderr_logfile=/dev/stderr
stderr_logfile_maxbytes=0
EOF

# SET TimeZone
RUN cp /usr/share/zoneinfo/Asia/Jakarta /etc/localtime
RUN echo 'Asia/Jakarta' > /etc/timezone

# ADD empty cronjob
COPY includes/system/docker/cronjob /etc/crontabs/root
RUN touch /var/log/cron.log
RUN cat <<'EOF' >> /etc/supervisord.conf

[program:crond]
command=/usr/sbin/crond -f -l 8
autostart=true
autorestart=true
priority=25
startretries=5
EOF

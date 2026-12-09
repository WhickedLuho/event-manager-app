FROM mysql:8.4

# InnoDB TDE: the global manifest next to mysqld loads the keyring component.
COPY mysqld.my /usr/sbin/mysqld.my
COPY component_keyring_file.cnf /usr/lib64/mysql/plugin/component_keyring_file.cnf
COPY my.cnf /etc/mysql/conf.d/app.cnf

# The key file is outside the data directory, on a separate volume (a MySQL requirement).
RUN mkdir -p /var/lib/mysql-keyring \
    && chown mysql:mysql /var/lib/mysql-keyring \
    && chmod 750 /var/lib/mysql-keyring \
    && chmod 644 /usr/sbin/mysqld.my /usr/lib64/mysql/plugin/component_keyring_file.cnf

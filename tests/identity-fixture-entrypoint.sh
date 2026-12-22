#!/bin/ash
set -eu
[ "${PAYWARR_IDENTITY_FIXTURE:-}" = 1 ] && [ -d /pw-source/extensions/Servers/Paywarr ] || exit 2
cd /app
rm -rf extensions/Servers/Wizarr extensions/Servers/Paywarr extensions_default/Servers/Wizarr
cp -r /pw-source/extensions/Servers/Paywarr extensions/Servers/Paywarr
for module in PaywarrSeasons PaywarrStats; do
  rm -rf "extensions/Others/$module"
  cp -r "/pw-source/extensions/Others/$module" "extensions/Others/$module"
done
chown -R nginx:nginx extensions/Servers/Paywarr extensions/Others/PaywarrSeasons extensions/Others/PaywarrStats
sh /pw-source/tools/paymenter-server-identity.sh /app
exec /bin/ash /pw-source/docker/entrypoint.sh supervisord -n -c /etc/supervisord.conf

#!/bin/bash
set -e

echo "[$(date +'%Y-%m-%d %H:%M:%S')] Starting restore..."

# Lancer le restore en arrière-plan
nohup php scripts/restore.php > /tmp/restore.log 2>&1 &

echo "[$(date +'%Y-%m-%d %H:%M:%S')] Restore launched in background"
exit 0

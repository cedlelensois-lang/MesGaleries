#!/usr/bin/env sh
# Construit mesgaleries.zip (dossier « mesgaleries/ », sans les fichiers de développement)
# à partir de la version enregistrée dans git (HEAD par défaut, ou l'étiquette donnée).
# Usage : bin/build-zip.sh [v1.13.0]
set -e
REF="${1:-HEAD}"
cd "$(dirname "$0")/.."
git archive --format=zip --prefix=mesgaleries/ -o mesgaleries.zip "$REF"
echo "mesgaleries.zip créé à partir de $REF"

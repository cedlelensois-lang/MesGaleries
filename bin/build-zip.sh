#!/usr/bin/env sh
# Construit mesgalleries.zip (dossier « mesgalleries/ », sans les fichiers de développement)
# à partir de la version enregistrée dans git (HEAD par défaut, ou l'étiquette donnée).
# Usage : bin/build-zip.sh [v1.12.0]
set -e
REF="${1:-HEAD}"
cd "$(dirname "$0")/.."
git archive --format=zip --prefix=mesgalleries/ -o mesgalleries.zip "$REF"
echo "mesgalleries.zip créé à partir de $REF"

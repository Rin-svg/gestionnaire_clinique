#!/bin/bash
# generate_bg.sh — Génère des SVG de placeholder pour les fonds de page
# Ces fichiers doivent être remplacés par de vraies photos en production.

IMGDIR="/home/claude/clinique/assets/images"
mkdir -p "$IMGDIR"

# Fonction : créer un SVG de fond thématique
create_bg() {
  local file="$1"
  local color1="$2"
  local color2="$3"
  local icon="$4"
  local label="$5"

  cat > "$IMGDIR/$file" <<EOF
<svg xmlns="http://www.w3.org/2000/svg" width="1920" height="1080" viewBox="0 0 1920 1080">
  <defs>
    <radialGradient id="g" cx="50%" cy="40%" r="65%">
      <stop offset="0%"   stop-color="$color1" stop-opacity="0.9"/>
      <stop offset="100%" stop-color="$color2" stop-opacity="1"/>
    </radialGradient>
    <filter id="blur"><feGaussianBlur stdDeviation="28"/></filter>
  </defs>
  <rect width="1920" height="1080" fill="url(#g)"/>
  <!-- Cercles décoratifs -->
  <circle cx="200"  cy="200"  r="300" fill="white" fill-opacity="0.02" filter="url(#blur)"/>
  <circle cx="1700" cy="900"  r="400" fill="white" fill-opacity="0.025" filter="url(#blur)"/>
  <circle cx="960"  cy="540"  r="500" fill="white" fill-opacity="0.015" filter="url(#blur)"/>
  <!-- Croix médicale centrale -->
  <rect x="900" y="460" width="120" height="40" rx="8" fill="white" fill-opacity="0.06"/>
  <rect x="940" y="420" width="40"  height="120" rx="8" fill="white" fill-opacity="0.06"/>
  <!-- Grille de points -->
  <pattern id="dots" x="0" y="0" width="60" height="60" patternUnits="userSpaceOnUse">
    <circle cx="2" cy="2" r="1.5" fill="white" fill-opacity="0.04"/>
  </pattern>
  <rect width="1920" height="1080" fill="url(#dots)"/>
  <!-- Label -->
  <text x="960" y="980" font-family="Georgia,serif" font-size="28" fill="white"
        fill-opacity="0.15" text-anchor="middle" letter-spacing="8">$label</text>
</svg>
EOF
  echo "Créé : $file"
}

create_bg "bg_accueil.jpg"       "#0d2535" "#061018" "✚" "CLINIQUEWEB — ACCUEIL"
create_bg "bg_dashboard.jpg"     "#0a2030" "#04121a" "📊" "CLINIQUEWEB — TABLEAU DE BORD"
create_bg "bg_patients.jpg"      "#0e2040" "#06101e" "👥" "CLINIQUEWEB — PATIENTS"
create_bg "bg_dossier.jpg"       "#132035" "#081018" "📋" "CLINIQUEWEB — DOSSIER MÉDICAL"
create_bg "bg_agenda.jpg"        "#0d2530" "#051018" "📅" "CLINIQUEWEB — AGENDA"
create_bg "bg_consultation.jpg"  "#0f2535" "#07121c" "🩺" "CLINIQUEWEB — CONSULTATION"
create_bg "bg_admin.jpg"         "#201020" "#100818" "⚙" "CLINIQUEWEB — ADMINISTRATION"

echo ""
echo "✅ 7 images SVG de fond générées dans $IMGDIR"
echo "   Renommez-les ou remplacez-les par de vraies photos JPEG/WEBP pour la production."

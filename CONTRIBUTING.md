# Contribuer

Merci de votre intérêt pour MesGalleries !

- **Signaler un bogue ou proposer une idée** : ouvrez un ticket (*Issues*) en précisant les versions de WordPress, de PHP et de MesGalleries, les étapes pour reproduire et, si possible, une capture d'écran.
- **Proposer une modification** : faites un *fork*, créez une branche, puis ouvrez une *pull request* qui décrit le changement.

## Règles du code

- Compatibilité : PHP 7.4 à 8.4, WordPress 6.4 et plus récent.
- Style : [normes de codage WordPress](https://developer.wordpress.org/coding-standards/) (tabulations, Yoda, `array()`), commentaires en français.
- Sécurité : jeton (nonce) et vérification des droits sur toute action, validation des entrées, échappement des sorties, requêtes préparées.
- Les chaînes affichées passent par les fonctions de traduction avec le domaine `mesgalleries` ; régénérez le modèle avec `python3 bin/make-pot.py`.
- Aucune ressource externe (CDN, police, script) côté visiteur.
- Pensez à l'accessibilité : navigation au clavier, `aria-*`, textes alternatifs, respect de « réduire les animations ».

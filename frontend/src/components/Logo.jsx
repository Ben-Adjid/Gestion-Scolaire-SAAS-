import { useId } from 'react'

// Identité visuelle de la plateforme : un soleil levant derrière un livre ouvert, sur un fond bleu dégradé.
// Le symbole rappelle l'école (le livre) et la réussite qui se lève (le soleil).
// Les couleurs sont fixes pour rester lisibles sur tous les thèmes d'école.

export const COULEUR_MARQUE = '#1E3A8A'
export const COULEUR_OR = '#F59E0B'

// Marque seule : favicon, icône de l'écran d'accueil, avatar. Chaque instance a ses propres identifiants de dégradé.
export function LogoMarque({ taille = 40, title = 'EduGestion', className }) {
  const id = useId().replace(/:/g, '')
  const fond = `${id}-fond`
  const halo = `${id}-halo`
  const soleil = `${id}-soleil`

  return (
    <svg
      xmlns="http://www.w3.org/2000/svg"
      viewBox="0 0 512 512"
      width={taille}
      height={taille}
      role="img"
      aria-label={title}
      className={className}
    >
      <defs>
        <linearGradient id={fond} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor={COULEUR_MARQUE} />
          <stop offset="1" stopColor="#4338CA" />
        </linearGradient>
        <radialGradient id={halo} cx="0.8" cy="0.1" r="0.7">
          <stop offset="0" stopColor="#93C5FD" stopOpacity="0.5" />
          <stop offset="1" stopColor="#93C5FD" stopOpacity="0" />
        </radialGradient>
        <linearGradient id={soleil} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#FDE68A" />
          <stop offset="1" stopColor={COULEUR_OR} />
        </linearGradient>
      </defs>
      <rect width="512" height="512" rx="112" fill={`url(#${fond})`} />
      <rect width="512" height="512" rx="112" fill={`url(#${halo})`} />
      <circle cx="256" cy="206" r="108" fill="none" stroke="#FDE68A" strokeOpacity="0.35" strokeWidth="8" />
      <circle cx="256" cy="206" r="80" fill={`url(#${soleil})`} />
      <ellipse cx="256" cy="414" rx="176" ry="14" fill="#0B1B4D" opacity="0.28" />
      <path d="M256 298 C214 270 152 264 96 278 V390 C152 376 214 382 256 410 C298 382 360 376 416 390 V278 C360 264 298 270 256 298 Z" fill="#FFFFFF" />
      <path d="M256 298 V410" stroke="#C7D2FE" strokeWidth="6" strokeLinecap="round" />
      <path d="M130 318 C170 308 212 312 236 326" fill="none" stroke="#C7D2FE" strokeWidth="6" strokeLinecap="round" />
      <path d="M130 352 C170 342 212 346 236 360" fill="none" stroke="#C7D2FE" strokeWidth="6" strokeLinecap="round" />
      <path d="M382 318 C342 308 300 312 276 326" fill="none" stroke="#C7D2FE" strokeWidth="6" strokeLinecap="round" />
      <path d="M382 352 C342 342 300 346 276 360" fill="none" stroke="#C7D2FE" strokeWidth="6" strokeLinecap="round" />
    </svg>
  )
}

// Logo complet : marque et nom. Utilisé sur la page de connexion et dans la barre latérale.
export default function Logo({ taille = 44, className }) {
  return (
    <div className={`logo-complet ${className || ''}`}>
      <LogoMarque taille={taille} />
      <div className="logo-complet-texte">
        <span className="logo-complet-nom">EduGestion</span>
        <span className="logo-complet-sous">Gestion scolaire</span>
      </div>
    </div>
  )
}

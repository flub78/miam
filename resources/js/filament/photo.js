/**
 * Champs photo, reconnus à leur `App\Filament\App\Forms\BoutonPhoto` : le bouton ouvre
 * l'appareil photo et dépose la photo dans le champ voisin comme si elle avait été
 * choisie dans la galerie ; toute photo choisie est réduite avant l'envoi. Une image
 * glissée ou collée ne l'est pas : le champ refuse celle qui est trop lourde.
 */
const COTE_MAX = 2000

/** Une image déjà petite et légère (en octets) est transmise telle quelle. */
const POIDS_LEGER = 1024 * 1024

/**
 * Une photo de téléphone dépasse souvent la taille admise par l'assistant ; réduite,
 * elle s'envoie aussi plus vite en 4G. Une image que le navigateur ne sait pas lire
 * est transmise telle quelle : le champ dit alors ce qui ne convient pas.
 */
const reduire = async (fichier) => {
    try {
        const image = await createImageBitmap(fichier, { imageOrientation: 'from-image' })
        const echelle = Math.min(1, COTE_MAX / Math.max(image.width, image.height))

        if (echelle === 1 && fichier.size <= POIDS_LEGER) {
            image.close()

            return fichier
        }

        const canvas = document.createElement('canvas')

        canvas.width = Math.round(image.width * echelle)
        canvas.height = Math.round(image.height * echelle)
        const dessin = canvas.getContext('2d')

        // le JPEG n'a pas de transparence : sans fond, elle deviendrait noire
        dessin.fillStyle = '#fff'
        dessin.fillRect(0, 0, canvas.width, canvas.height)
        dessin.drawImage(image, 0, 0, canvas.width, canvas.height)
        image.close()

        const contenu = await new Promise((suite) => canvas.toBlob(suite, 'image/jpeg', 0.85))

        return contenu ? new File([contenu], 'photo.jpg', { type: 'image/jpeg' }) : fichier
    } catch {
        return fichier
    }
}

/** Évènements émis après réduction, à laisser parvenir à FilePond. */
const reduits = new WeakSet()

// en phase de capture : avant l'écouteur que FilePond pose sur son sélecteur
document.addEventListener(
    'change',
    async (evenement) => {
        const selecteur = evenement.target

        if (
            reduits.has(evenement) ||
            !selecteur.matches?.('.filepond--browser') ||
            !selecteur.closest('.fi-fo-field')?.querySelector('.miam-prendre-photo')
        ) {
            return
        }

        evenement.stopImmediatePropagation()

        const depot = new DataTransfer()

        // une à la fois : décodées ensemble, elles satureraient la mémoire d'un téléphone
        for (const fichier of [...selecteur.files]) {
            depot.items.add(await reduire(fichier))
        }

        const suite = new Event('change', { bubbles: true })

        reduits.add(suite)
        selecteur.files = depot.files
        selecteur.dispatchEvent(suite)
    },
    true,
)

window.miamPrendrePhoto = (bouton) => {
    const champ = bouton.closest('.fi-fo-field')
    const appareil = document.createElement('input')

    appareil.type = 'file'
    appareil.accept = 'image/*'
    appareil.setAttribute('capture', 'environment')
    appareil.hidden = true
    appareil.addEventListener('cancel', () => appareil.remove())
    appareil.addEventListener('change', () => {
        const [photo] = appareil.files
        const depot = new DataTransfer()

        appareil.remove()

        if (!photo) {
            return
        }

        depot.items.add(photo)

        const selecteur = champ.querySelector('.filepond--browser')

        selecteur.files = depot.files
        selecteur.dispatchEvent(new Event('change', { bubbles: true }))
    })
    // hors de la page, le navigateur pourrait l'effacer pendant la prise de vue
    document.body.append(appareil)
    appareil.click()
}

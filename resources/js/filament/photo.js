/**
 * Prise de photo directe (`App\Filament\App\Forms\BoutonPhoto`) : ouvre l'appareil
 * photo, réduit l'image, puis la dépose dans le champ d'envoi voisin comme si elle
 * avait été choisie dans la galerie.
 */
const COTE_MAX = 2000

/**
 * Une photo de téléphone dépasse souvent la taille admise par l'assistant ; réduite,
 * elle s'envoie aussi plus vite en 4G. Une image que le navigateur ne sait pas lire
 * est transmise telle quelle : le champ dit alors ce qui ne convient pas.
 */
const reduire = async (fichier) => {
    try {
        const image = await createImageBitmap(fichier, { imageOrientation: 'from-image' })
        const echelle = Math.min(1, COTE_MAX / Math.max(image.width, image.height))
        const canvas = document.createElement('canvas')

        canvas.width = Math.round(image.width * echelle)
        canvas.height = Math.round(image.height * echelle)
        canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height)
        image.close()

        const contenu = await new Promise((suite) => canvas.toBlob(suite, 'image/jpeg', 0.85))

        return contenu ? new File([contenu], 'photo.jpg', { type: 'image/jpeg' }) : fichier
    } catch {
        return fichier
    }
}

window.miamPrendrePhoto = (bouton) => {
    const champ = bouton.closest('.fi-fo-field')
    const appareil = document.createElement('input')

    appareil.type = 'file'
    appareil.accept = 'image/*'
    appareil.setAttribute('capture', 'environment')
    appareil.hidden = true
    appareil.addEventListener('cancel', () => appareil.remove())
    appareil.addEventListener('change', async () => {
        const [photo] = appareil.files
        const depot = new DataTransfer()

        appareil.remove()

        if (!photo) {
            return
        }

        depot.items.add(await reduire(photo))

        const selecteur = champ.querySelector('.filepond--browser')

        selecteur.files = depot.files
        selecteur.dispatchEvent(new Event('change', { bubbles: true }))
    })
    // hors de la page, le navigateur pourrait l'effacer pendant la prise de vue
    document.body.append(appareil)
    appareil.click()
}

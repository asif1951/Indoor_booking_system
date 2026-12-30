/**
 * Upload er age browser-ei chobi chhoto kore (boro MB file -> KB), tai save fast hoy.
 * Fail hole / dorkar na hole original file-i ferot dey, upload kokhono atkay na.
 */
export async function shrinkImage(file, maxSide = 1600, quality = 0.86) {
    if (!file || !/^image\/(png|jpe?g|webp|bmp|avif)$/i.test(file.type)) return file
    try {
        const bmp = await createImageBitmap(file)
        const scale = Math.min(1, maxSide / Math.max(bmp.width, bmp.height))
        if (scale === 1 && file.size < 150 * 1024) {
            bmp.close?.()
            return file
        }
        const canvas = document.createElement('canvas')
        canvas.width = Math.max(1, Math.round(bmp.width * scale))
        canvas.height = Math.max(1, Math.round(bmp.height * scale))
        const ctx = canvas.getContext('2d')
        ctx.imageSmoothingQuality = 'high'
        ctx.drawImage(bmp, 0, 0, canvas.width, canvas.height)
        bmp.close?.()

        const encode = (type) => new Promise((res) => canvas.toBlob(res, type, quality))
        let blob = await encode('image/webp')
        // Safari WebP banate pare na (PNG dey): JPEG photo hole JPEG-i thakuk, PNG/WebP te transparency thake
        if (blob && blob.type !== 'image/webp' && /jpe?g/i.test(file.type)) blob = await encode('image/jpeg')
        if (!blob || blob.size >= file.size) return file

        const ext = { 'image/webp': 'webp', 'image/jpeg': 'jpg', 'image/png': 'png' }[blob.type]
        if (!ext) return file
        return new File([blob], (file.name.replace(/\.[^.]*$/, '') || 'image') + '.' + ext, { type: blob.type })
    } catch (e) {
        return file
    }
}

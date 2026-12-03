/** @type {import('next').NextConfig} */
const nextConfig = {
  // Sito statico: la build produce la cartella out/ (HTML/CSS/JS) caricata via FTP
  // sull'hosting Aruba. Tutta la logica server è nel backend PHP (cartella api/ del repo).
  output: 'export',
  // /pagina/ → /pagina/index.html: Apache serve le pagine senza regole extra
  trailingSlash: true,
  images: { unoptimized: true },
  // Gli header di sicurezza sono in deploy/.htaccess (con export statico Next non li applica)
}

export default nextConfig

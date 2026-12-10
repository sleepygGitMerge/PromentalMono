/** @type {import('tailwindcss').Config} */
module.exports = {
    content: ['./index.html', './polityka-prywatnosci.html', './assets/js/**/*.js'],
    darkMode: 'class',
    theme: {
        extend: {
            fontFamily: {
                sans: ['"Inter Variable"', 'Inter', 'system-ui', 'sans-serif'],
            },
            colors: {
                brand: {
                    50: '#e2efe7',
                    100: '#d6ebdd',
                    200: '#c6e8bb',
                    300: '#9bc4ae',
                    400: '#7cba64',
                    500: '#436353',
                    600: '#3f7a2e',
                    700: '#1e533c',
                    900: '#0e433a',
                },
                ink: '#1f293f',
                surface: '#f4f7f4',
            },
        },
    },
    plugins: [],
};

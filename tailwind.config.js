import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Vendigo dark surfaces
                ink: {
                    950: '#050505',
                    900: '#0c0c0c',
                    800: '#111111',
                    700: '#151515',
                    600: '#1d1d1d',
                    500: '#292929',
                    400: '#333333',
                },
                // Vendigo accents
                brand: {
                    lime: '#b8ff00',
                    orange: '#ff9d2e',
                    purple: '#7c20ff',
                    pink: '#f02caa',
                    teal: '#00c5a5',
                    red: '#ff3038',
                    green: '#00e879',
                },
            },
            screens: {
                xs: '420px',
            },
        },
    },

    plugins: [forms],
};

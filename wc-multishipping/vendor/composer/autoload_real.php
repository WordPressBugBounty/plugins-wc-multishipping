<?php


class ComposerAutoloaderInitbc1c69e9dba3f654b10dd63f0ee8b22c
{
    private static $loader;

    public static function loadClassLoader($class)
    {
        if ('Composer\Autoload\ClassLoader' === $class) {
            require __DIR__ . '/ClassLoader.php';
        }
    }

    public static function getLoader()
    {
        if (null !== self::$loader) {
            return self::$loader;
        }

        require __DIR__ . '/platform_check.php';

        spl_autoload_register(array('ComposerAutoloaderInitbc1c69e9dba3f654b10dd63f0ee8b22c', 'loadClassLoader'), true, true);
        self::$loader = $loader = new \Composer\Autoload\ClassLoader(\dirname(__DIR__));
        spl_autoload_unregister(array('ComposerAutoloaderInitbc1c69e9dba3f654b10dd63f0ee8b22c', 'loadClassLoader'));

        require __DIR__ . '/autoload_static.php';
        call_user_func(\Composer\Autoload\ComposerStaticInitbc1c69e9dba3f654b10dd63f0ee8b22c::getInitializer($loader));

        $loader->register(true);

        return $loader;
    }
}

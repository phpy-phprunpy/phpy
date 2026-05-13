import php


def get_phpinfo():
    php.call('ob_start')
    php.phpinfo()
    return php.call('ob_get_clean')

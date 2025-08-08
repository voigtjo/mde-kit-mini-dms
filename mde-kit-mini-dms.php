<?php
/*
Plugin Name: MDEKit Mini-DMS
Description: Ein Mini-DMS zur Verwaltung von .mde- und .css-Dateien (create, read, update, delete) mit API und Web-UI
Version: 1.3
Author: Deine Firma
*/

const MDEKIT_DIR = 'mdekit';
const MDEKIT_ALLOWED_EXT = ['mde', 'css'];

add_action('admin_menu', 'mdekit_dms_menu');
add_action('admin_post_mdekit_save', 'mdekit_dms_save');
add_action('admin_post_mdekit_delete', 'mdekit_dms_delete');

function mdekit_dms_menu() {
    add_menu_page('MDEKit DMS', 'MDEKit DMS', 'manage_options', 'mdekit-dms', 'mdekit_dms_page');
}

function mdekit_get_upload_dir() {
    $upload = wp_upload_dir();
    $dir = $upload['basedir'] . '/' . MDEKIT_DIR;
    if (!file_exists($dir)) {
        mkdir($dir, 0755, true);
    }
    return $dir;
}

function mdekit_get_files() {
    $dir = mdekit_get_upload_dir();
    return array_filter(scandir($dir), function ($f) {
        return in_array(pathinfo($f, PATHINFO_EXTENSION), MDEKIT_ALLOWED_EXT);
    });
}

function mdekit_dms_page() {
    if (!current_user_can('manage_options')) return;

    $file = $_GET['file'] ?? '';
    $content = '';
    $ext = pathinfo($file, PATHINFO_EXTENSION);
    $is_edit = ($file !== '' && $file !== 'new' && in_array($ext, MDEKIT_ALLOWED_EXT));

    if ($is_edit) {
        $path = mdekit_get_upload_dir() . '/' . $file;
        if (file_exists($path)) {
            $content = file_get_contents($path);
        }
    }

    echo '<div class="wrap"><h1>MDEKit DMS</h1><div style="display: flex; gap: 2em; align-items: flex-start">';

    // Linke Spalte
    echo '<div style="flex: 1 1 25%">';
    echo '<h2>Vorhandene Dateien</h2><ul>';
    foreach (mdekit_get_files() as $f) {
        $url = admin_url('admin.php?page=mdekit-dms&file=' . urlencode($f));
        echo '<li><a href="' . esc_url($url) . '">' . esc_html($f) . '</a></li>';
    }
    echo '</ul><p><a class="button button-primary" href="' . admin_url('admin.php?page=mdekit-dms&file=new') . '">Neu</a></p>';
    echo '</div>';

    // Rechte Spalte
    echo '<div style="flex: 1 1 70%">';
    echo '<form method="post" action="' . admin_url('admin-post.php') . '">
        <input type="hidden" name="action" value="mdekit_save">
        <input type="hidden" name="original_name" value="' . esc_attr($is_edit ? $file : '') . '">';

    // Buttons oben
    echo '<div style="display: flex; justify-content: space-between; margin-bottom: 1em">
        <input type="submit" class="button button-primary" value="' . ($is_edit ? 'Speichern' : 'Erstellen') . '">';
    if ($is_edit) {
        $nonce_url = wp_nonce_url(admin_url('admin-post.php?action=mdekit_delete&file=' . urlencode($file)), 'mdekit_delete_' . $file);
        echo '<a href="' . esc_url($nonce_url) . '" class="button button-secondary" onclick="return confirm(\'Wirklich löschen?\')">Löschen</a>';
    }
    echo '</div>';

    // Dateiname & Typauswahl
    $selected_ext = $is_edit ? $ext : 'mde';
    echo '<label>Dateiname (ohne Endung):</label><br>
        <input type="text" name="filename_base" value="' . esc_attr($is_edit ? basename($file, '.' . $ext) : '') . '" ' . ($is_edit ? 'readonly' : '') . '><br><br>
        <label>Dateityp:</label><br>';

    foreach (MDEKIT_ALLOWED_EXT as $option_ext) {
        echo '<label><input type="radio" name="filetype" value="' . esc_attr($option_ext) . '" ' .
            checked($option_ext, $selected_ext, false) . ($is_edit ? ' disabled' : '') . '> .' . esc_html($option_ext) . '</label> ';
    }

    // Textfeld
    echo '<br><br><label>Inhalt:</label><br>
        <textarea name="text" rows="20" cols="80">' . esc_textarea($content) . '</textarea><br><br>';

    echo '</form></div></div></div>';
}

function mdekit_dms_save() {
    if (!current_user_can('manage_options')) wp_die('Keine Berechtigung');

    $basename = sanitize_file_name($_POST['filename_base'] ?? '');
    $original = sanitize_file_name($_POST['original_name'] ?? '');
    $text = stripslashes($_POST['text'] ?? '');

    $extension = $_POST['filetype'] ?? '';
    // Falls keine übergeben wurde, aus Original ableiten
    if (!$extension && preg_match('/\.([a-z0-9]+)$/i', $original, $matches)) {
        $extension = strtolower($matches[1]);
    }

    if (!in_array($extension, MDEKIT_ALLOWED_EXT)) {
        wp_die('Ungültiger Dateityp: ' . esc_html($extension));
    }

    $name = $basename . '.' . $extension;

    if ($original && !preg_match('/^[\w\-]+\.(mde|css)$/', $original)) {
        wp_die('Ungültiger Ursprungsname');
    }

    $dir = mdekit_get_upload_dir();

    if ($original && $original !== $name) {
        @unlink($dir . '/' . $original);
    }

    file_put_contents($dir . '/' . $name, $text);

    wp_redirect(admin_url('admin.php?page=mdekit-dms&file=' . urlencode($name)));
    exit;
}

function mdekit_dms_delete() {
    if (!current_user_can('manage_options')) wp_die('Keine Berechtigung');

    $file = sanitize_file_name($_GET['file'] ?? '');
    check_admin_referer('mdekit_delete_' . $file);

    $path = mdekit_get_upload_dir() . '/' . $file;
    if (file_exists($path)) unlink($path);

    wp_redirect(admin_url('admin.php?page=mdekit-dms'));
    exit;
}

class MDEKitDMS {
    public static function get($filename) {
        $path = mdekit_get_upload_dir() . '/' . sanitize_file_name($filename);
        return file_exists($path) ? file_get_contents($path) : null;
    }

    public static function put($filename, $content) {
        $path = mdekit_get_upload_dir() . '/' . sanitize_file_name($filename);
        return file_put_contents($path, $content);
    }

    public static function delete($filename) {
        $path = mdekit_get_upload_dir() . '/' . sanitize_file_name($filename);
        return file_exists($path) ? unlink($path) : false;
    }

    public static function list() {
        return mdekit_get_files();
    }
}
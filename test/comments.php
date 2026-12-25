<?php
/* Copyright (C) 2026      SCTG Development - Ronan Le Meillat
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *	\file       essentialdocs/test/comments.php
 *	\ingroup    essentialdocs
 *	\brief      Checks that each PHP file has at least 30 lines of comment for 100 lines of code
 *
 * Usage: php test/comments.php. Licence notices are not counted: they explain
 * nothing about the code, and would let a file without any comment pass.
 */

if (PHP_SAPI !== 'cli') {
	die("Command line only\n");
}

$bad = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__), FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
	if ($file->getExtension() !== 'php') {
		continue;
	}
	// The parser tells comments from strings, which a search for "//" does not.
	$lines = array('code' => array(), 'comment' => array());
	foreach (PhpToken::tokenize(file_get_contents($file->getPathname())) as $token) {
		if ($token->is(T_WHITESPACE) || $token->is(T_OPEN_TAG) || strpos($token->text, 'This program is free software') !== false) {
			continue;
		}
		$type = $token->is(array(T_COMMENT, T_DOC_COMMENT)) ? 'comment' : 'code';
		for ($i = 0; $i <= substr_count(rtrim($token->text), "\n"); $i++) {
			$lines[$type][$token->line + $i] = true;
		}
	}
	$ratio = count($lines['code']) ? 100 * count($lines['comment']) / count($lines['code']) : 100;
	if ($ratio < 30) {
		$bad++;
		printf("FAIL  %s: %d %%\n", substr($file->getPathname(), strlen(dirname(__DIR__)) + 1), $ratio);
	}
}
print $bad ? $bad." file(s) below 30 %\n" : "ok    every file has at least 30 % of comments\n";
exit($bad ? 1 : 0);

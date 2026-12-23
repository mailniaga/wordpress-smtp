<?php

namespace Webimpian\MailniagaWPConnector;

/** Plain text copy of an HTML email. Returns '' when there is no usable text. */
class MailniagaPlainText {
	private const ATTRIBUTES = '(?:\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*+)?';

	private const PARAGRAPHS = 'p|h[1-6]|ul|ol|table|blockquote|hr|div|section|article|header|footer';

	public static function from_html(string $html): string {
		if (!preg_match('//u', $html)) {
			return '';
		}

		// Not HTML at all, e.g. WordPress password reset emails: the line breaks are the layout.
		if (!preg_match('~</?[a-z][a-z0-9]*' . self::ATTRIBUTES . '\s*/?>~i', $html)) {
			return self::tidy(str_replace("\r", "\n", str_replace("\r\n", "\n", $html)));
		}

		$steps = [
			'~<!--.*?-->~s'                                     => '',
			'~<(head|style|script|title)\b[^>]*>.*?</\1\s*>~is' => '',
			'~\s+~u'                                            => ' ',
		];

		foreach ($steps as $pattern => $replacement) {
			$html = preg_replace($pattern, $replacement, $html);
			if ($html === null) {
				return '';
			}
		}

		$html = preg_replace_callback('~<img' . self::ATTRIBUTES . '\s*/?>~i', static function (array $match): string {
			return self::attribute($match[0], 'alt');
		}, $html);

		$html = $html === null ? null : preg_replace_callback('~(<a' . self::ATTRIBUTES . '>)(.*?)</a\s*>~is', static function (array $match): string {
			return self::link(self::attribute($match[1], 'href'), $match[2]);
		}, $html);

		if ($html === null) {
			return '';
		}

		$steps = [
			'~ ?<br' . self::ATTRIBUTES . '\s*/?> ?~i'                                => "\n",
			'~ ?<li' . self::ATTRIBUTES . '> ?~i'                                     => "\n- ",
			'~ ?<tr' . self::ATTRIBUTES . '> ?~i'                                     => "\n",
			'~ ?</?t[dh]' . self::ATTRIBUTES . '> ?~i'                                => ' ',
			'~ ?</?(?:' . self::PARAGRAPHS . ')\b' . self::ATTRIBUTES . '\s*/?> ?~i' => "\n\n",
			'~</?[a-z!][a-z0-9:-]*' . self::ATTRIBUTES . '\s*/?>~i'                   => '',
		];

		foreach ($steps as $pattern => $replacement) {
			$html = preg_replace($pattern, $replacement, $html);
			if ($html === null) {
				return '';
			}
		}

		return self::tidy(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}

	private static function link(string $href, string $inner): string {
		$text = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \n\u{00A0}");
		$url  = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if (!preg_match('~^(?:https?://|mailto:|tel:)~i', $url)) {
			return $inner;
		}

		$address = (string) preg_replace('~^(?:mailto|tel):~i', '', $url);

		if ($text === '') {
			return self::escape($address);
		}

		if (rtrim($text, '/') === rtrim($address, '/')) {
			return $inner;
		}

		return $inner . ' (' . self::escape($address) . ')';
	}

	private static function escape(string $text): string {
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}

	private static function attribute(string $tag, string $name): string {
		// Ignore attribute-like text inside another attribute's quoted value.
		$skip = '(?:"[^"]*"|\'[^\']*\')(*SKIP)(*F)|';
		return preg_match('~' . $skip . '\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $match) ? end($match) : '';
	}

	private static function tidy(string $text): string {
		$steps = [
			// Invisible padding after an email's preview text. Single joiners stay: emoji and Jawi need them.
			'~(?:[\x{200B}-\x{200F}\x{FEFF}\x{034F}\x{00AD}\x{2007}][ \x{00A0}]*){3,}~u' => ' ',
			'~[ \t\x{00A0}]+~u'                                                          => ' ',
			'~ ?\n ?~'                                                                   => "\n",
			'~\n{3,}~'                                                                   => "\n\n",
		];

		foreach ($steps as $pattern => $replacement) {
			$text = preg_replace($pattern, $replacement, $text);
			if ($text === null) {
				return '';
			}
		}

		return trim($text);
	}
}

<?php
/**
 * Markdown 原本からメタデータ、参照と表示用の HTML を作る。
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

use DomainException;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Environment\Environment;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Node\Block\AbstractBlock;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Node\Inline\Newline;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Node\Inline\Text;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Node\Node;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Node\StringContainerInterface;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Parser\MarkdownParser;
use OleinDesign\AdminManual\Vendor\League\CommonMark\Renderer\HtmlRenderer;
use OleinDesign\AdminManual\Vendor\Symfony\Component\Yaml\Exception\ParseException;
use OleinDesign\AdminManual\Vendor\Symfony\Component\Yaml\Yaml;

final class Markdown {

	private MarkdownParser $parser;
	private HtmlRenderer $renderer;

	public function __construct() {
		$environment = new Environment(
			array(
				'html_input'              => 'strip',
				'allow_unsafe_links'      => false,
				'max_nesting_level'       => 32,
				'max_delimiters_per_line' => 1000,
				'table'                   => array(
					'wrap' => array(
						'enabled'    => true,
						'attributes' => array(
							'class'    => 'od-admin-manual-table',
							'tabindex' => '0',
						),
					),
				),
			)
		);
		$environment->addExtension( new CommonMarkCoreExtension() );
		$environment->addExtension( new GithubFlavoredMarkdownExtension() );
		$this->parser   = new MarkdownParser( $environment );
		$this->renderer = new HtmlRenderer( $environment );
	}

	public static function valid_capability( string $value ): bool {
		return (bool) preg_match( '/^[a-z][a-z0-9_-]{0,99}$/D', $value ) && 'do_not_allow' !== $value;
	}

	public function split( string $source ): array {
		$body = str_starts_with( $source, "\xEF\xBB\xBF" ) ? substr( $source, 3 ) : $source;
		if ( ! preg_match( '/\A---[ \t]*\R/', $body, $open ) ) {
			return array( array(), $body );
		}
		// 区切りのない先頭の水平線は Markdown として扱う。
		$after_open = substr( $body, strlen( $open[0] ) );
		if ( ! preg_match( '/^---[ \t]*(?:\R|\z)/m', $after_open, $close, PREG_OFFSET_CAPTURE ) ) {
			return array( array(), $body );
		}
		$yaml = substr( $after_open, 0, $close[0][1] );
		if ( strlen( $yaml ) > 16384 ) {
			throw new DomainException( 'yaml' );
		}
		try {
			$fields = Yaml::parse( $yaml, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE | Yaml::PARSE_EXCEPTION_ON_ALIAS );
		} catch ( ParseException ) {
			throw new DomainException( 'yaml' );
		}
		if ( null !== $fields && ( ! is_array( $fields ) || ( $fields && array_is_list( $fields ) ) ) ) {
			throw new DomainException( 'yaml' );
		}
		return array( $fields ?? array(), substr( $after_open, $close[0][1] + strlen( $close[0][0] ) ) );
	}

	public function describe( string $path, string $source ): array {
		list( $fields, $body ) = $this->split( $source );
		$doc                   = $this->parser->parse( $body );
		$row                   = array(
			'title'          => '',
			'description'    => '',
			'updated'        => '',
			'category'       => '',
			'order'          => null,
			'category_order' => null,
			'capability'     => '',
			'denied'         => false,
			'anchors'        => array(),
			'images'         => array(),
			'links'          => array(),
			'warnings'       => array(),
		);

		foreach ( array( 'title', 'description', 'updated', 'category' ) as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				if ( is_string( $fields[ $key ] ) ) {
					$row[ $key ] = trim( $fields[ $key ] );
				} else {
					$row['warnings'][] = $key;
				}
			}
		}
		foreach ( array( 'order', 'category_order' ) as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				if ( is_int( $fields[ $key ] ) && $fields[ $key ] >= 0 ) {
					$row[ $key ] = $fields[ $key ];
				} else {
					$row['warnings'][] = $key;
				}
			}
		}
		if ( array_key_exists( 'capability', $fields ) ) {
			if ( is_string( $fields['capability'] ) && self::valid_capability( $fields['capability'] ) ) {
				$row['capability'] = $fields['capability'];
			} else {
				$row['denied']     = true;
				$row['warnings'][] = 'capability';
			}
		}

		$first_h1 = null;
		$used     = array();
		foreach ( $doc->iterator() as $node ) {
			if ( $node instanceof Heading ) {
				$label            = self::text( $node );
				$row['anchors'][] = self::unique_anchor( $label, $used );
				if ( 1 === $node->getLevel() && null === $first_h1 ) {
					$first_h1 = $label;
				}
			} elseif ( $node instanceof Image || ( $node instanceof Link && ! self::external( $node->getUrl() ) ) ) {
				$group           = $node instanceof Image ? 'images' : 'links';
				$row[ $group ][] = $node->getUrl();
			}
		}
		if ( '' === $row['title'] ) {
			$name         = substr( $path, (int) strrpos( '/' . $path, '/' ) );
			$row['title'] = null !== $first_h1 && '' !== $first_h1 ? $first_h1 : substr( $name, 0, (int) strrpos( $name, '.' ) );
		}
		$row['images'] = array_values( array_unique( $row['images'] ) );
		$row['links']  = array_values( array_unique( $row['links'] ) );
		return $row;
	}

	public function render( string $source, string $title, callable $link, callable $image ): array {
		list( , $body ) = $this->split( $source );
		$document       = $this->parser->parse( $body );
		$toc            = array();
		$used           = array();
		$title_id       = '';

		foreach ( $document->iterator() as $node ) {
			if ( $node instanceof Heading ) {
				$label = self::text( $node );
				$id    = self::unique_anchor( $label, $used );
				$level = $node->getLevel();
				if ( 1 === $level && $node === $document->firstChild() && $title === $label ) {
					$title_id = $id;
					$node->detach();
					continue;
				}
				$node->data->set( 'attributes/id', $id );
				$node->data->set( 'attributes/tabindex', '-1' );
				// 管理画面の H1 と記事タイトルの H2 の下に本文の見出しを配置する。
				$node->setLevel( min( 6, max( 3, $level + 1 ) ) );
				if ( in_array( $level, array( 2, 3 ), true ) ) {
					$toc[] = array(
						'id'    => $id,
						'label' => $label,
						'level' => $level,
					);
				}
			} elseif ( $node instanceof Link || $node instanceof Image ) {
				$original = $node->getUrl();
				$url      = $node instanceof Image ? $image( $original ) : ( self::external( $original ) ? $original : $link( $original ) );
				if ( null === $url ) {
					$node->replaceWith( new Text( self::text( $node ) ) );
				} else {
					$node->setUrl( $url );
				}
			}
		}

		$allowed          = wp_kses_allowed_html( 'post' );
		$allowed['input'] = array(
			'type'     => true,
			'checked'  => true,
			'disabled' => true,
			'class'    => true,
		);
		return array(
			'html'     => wp_kses( (string) $this->renderer->renderDocument( $document ), $allowed, array( 'http', 'https', 'mailto' ) ),
			'toc'      => $toc,
			'title_id' => $title_id,
		);
	}

	public static function anchor( string $text ): string {
		$text = preg_replace( '/[^\p{L}\p{N}_-]+/u', '-', mb_strtolower( $text ) );
		return trim( $text ?? '', '-' ) ?: 'section';
	}

	private static function unique_anchor( string $label, array &$used ): string {
		$base = self::anchor( $label );
		$id   = $base;
		for ( $suffix = 2; isset( $used[ $id ] ); ++$suffix ) {
			$id = $base . '-' . $suffix;
		}
		$used[ $id ] = true;
		return $id;
	}

	public function plain( string $source ): string {
		list( , $body ) = $this->split( $source );
		return self::text( $this->parser->parse( $body ), true );
	}

	private static function external( string $url ): bool {
		return (bool) preg_match( '~^(?:https?://|mailto:)~i', $url );
	}

	private static function text( Node $node, bool $block_spacing = false ): string {
		$text = '';
		foreach ( $node->iterator() as $child ) {
			if ( $block_spacing && $child instanceof AbstractBlock ) {
				$text .= ' ';
			}
			if ( $child instanceof HtmlInline || $child instanceof HtmlBlock ) {
				continue;
			}
			if ( $child instanceof StringContainerInterface ) {
				$text .= $child->getLiteral();
			} elseif ( $child instanceof Newline ) {
				$text .= ' ';
			}
		}
		return trim( $text );
	}
}

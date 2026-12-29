<?php
/**
 * Panel: team.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Activity as Log;
use RizDore\Ordering\Staff\Roles;
use RizDore\Ordering\Staff\Team as Members;

/** Who works here and what they may do. */
final class Team implements Part {

	/** Answer a form. */
	public function save( string $form, int $id, Sent $sent ): array {
		$name  = $sent->text( 'name', 60 );
		$email = $sent->email( 'email' );
		$role  = $sent->code( 'role', ...array_reverse( array_keys( Roles::RIGHTS ) ) );
		switch ( $form ) {
			case 'add':
				Members::add( $name, $email, $role );
				Log::note( 'member_added', $name );
				return array( 'invited' );
			case 'change':
				Members::change( $id, $name, $email, $role );
				Log::note( 'member_changed', $name );
				return array( 'saved' );
			case 'password':
				Members::new_password( $id );
				Log::note( 'member_password', Members::member( $id )->display_name );
				return array( 'password_mail' );
			case 'remove':
				$name = Members::member( $id )->display_name;
				Members::remove( $id );
				Log::note( 'member_removed', $name );
				return array( 'removed' );
		}
		throw Refused::because( 'account.old_form' );
	}

	/** List, one member or a new one. */
	public function show( Form $form, Sent $address ): void {
		$roles = array();
		foreach ( array_reverse( array_keys( Roles::RIGHTS ) ) as $role ) {
			$roles[ $role ] = Form::word( 'role_' . $role );
		}
		$id = $address->text( 'id', 20 );
		foreach ( Members::all() as $member ) {
			if ( (string) $member->ID === $id ) {
				$this->one( $form, $member, $roles );
				return;
			}
		}
		if ( 'new' === $id ) {
			$this->one( $form, null, $roles );
			return;
		}
		printf( '<p class="panel-actions"><a class="button-main" href="%s">%s</a></p><ul class="panel-list">', esc_url( Panel::url( 'team', array( 'id' => 'new' ) ) ), esc_html( Form::word( 'member_new' ) ) );
		foreach ( Members::all() as $member ) {
			printf( '<li><a href="%s"><strong>%s</strong></a> <span>%s</span> <span>%s</span></li>', esc_url( Panel::url( 'team', array( 'id' => $member->ID ) ) ), esc_html( $member->display_name ), esc_html( $roles[ Members::role( $member ) ] ), esc_html( '' === $member->user_email ? Form::word( 'member_no_email' ) : $member->user_email ) );
		}
		printf( '</ul><h2>%s</h2><dl class="panel-facts">', esc_html( Form::word( 'roles' ) ) );
		foreach ( $roles as $role => $name ) {
			printf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html( $name ), esc_html( Form::word( 'role_' . $role . '_text' ) ) );
		}
		echo '</dl>';
	}

	/**
	 * Form of one member.
	 *
	 * @param array<string, string> $roles Role => words.
	 */
	private function one( Form $form, ?\WP_User $member, array $roles ): void {
		printf( '<p><a href="%s">%s</a></p><h2>%s</h2>', esc_url( Panel::url( 'team' ) ), esc_html( Form::word( 'back_team' ) ), esc_html( $member ? $member->display_name : Form::word( 'member_new' ) ) );
		$form->open( 'team', $member ? 'change' : 'add', $member ? $member->ID : 0 );
		$form->text( 'name', 'name', $member ? $member->display_name : '', 'text', 'required|maxlength=60' );
		$form->text( 'email', 'email', $member ? $member->user_email : '', 'email', 'required|maxlength=100', $member ? '' : 'member_email_help' );
		$form->choose( 'role', 'role', $roles, $member ? Members::role( $member ) : 'rd_staff' );
		$form->close( $member ? 'save' : 'member_invite' );
		if ( $member ) {
			echo '<div class="panel-actions">';
			$form->button( 'team', 'password', $member->ID, 'member_password', 'button-plain', 'member_password_ask' );
			if ( get_current_user_id() !== $member->ID ) {
				$form->button( 'team', 'remove', $member->ID, 'member_remove', 'button-danger', 'member_remove_ask' );
			}
			echo '</div>';
		}
	}
}

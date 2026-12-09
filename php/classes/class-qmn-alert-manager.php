<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
* This class handles all of the alerts. Tells the admin if something was added successfully or not. 
*
* @since 4.4.0
*/
class MlwQmnAlertManager {

	public $alerts = array();

	/**
	 * How many alerts have been printed so far, so showPendingAlerts() prints only the newer ones.
	 *
	 * @var int
	 */
	private $printed = 0;

        /**
        * This function passes the alert message into the arrray $alerts
        *
        * @param $message This is the variable that contains the message to given as an alert.
        * @param $type This variable holds either success/error and displays the correct message accordingly. 
        * @since 4.4.0
        */
	public function newAlert( $message, $type ) {
		$this->alerts[] = array(
			'message' => $message,
			'type'    => $type,
		);
	}

        /**
        * This function shows the alerts. It shows either a success or error message. 
        *
        * @since 4.4.0
        */
	public function showAlerts() {
		$this->printAlerts( $this->alerts );
	}

	/**
	 * Shows the success and error alerts added since the last showAlerts() or showPendingAlerts() call.
	 *
	 * Some tabs save while they render (the Style tab), which is after the page printed its alerts.
	 * The quiz settings page calls this after the tab so those alerts are not lost.
	 *
	 * @since 12.0.0
	 */
	public function showPendingAlerts() {
		$pending = array_slice( $this->alerts, $this->printed );
		if ( ! empty( $pending ) ) {
			$this->printAlerts( $pending );
		}
	}

	/**
	 * Prints success and error alerts and remembers how many have been printed.
	 *
	 * @since 12.0.0
	 * @param array $alerts The alerts to print.
	 */
	private function printAlerts( $alerts ) {
		$this->printed = count( $this->alerts );
		$alert_list = "";
		foreach ( $alerts as $alert ) {
			if ( "success" === $alert['type'] ) {
				$alert_list .= "<div id=\"message\" class=\"updated below-h2\"><p><strong>".__('Success!', 'quiz-master-next')." </strong>".$alert["message"]."</p></div>";
			}
			if ( "error" === $alert['type'] ) {
				$alert_list .= "<div id=\"message\" class=\"error below-h2\"><p><strong>".__('Error!', 'quiz-master-next')." </strong>".$alert["message"]."</p></div>";
			}
		}
		echo apply_filters( 'qsm_alert_messages', $alert_list );
	}

	public function showWarnings() {
		$alert_list = "";
		foreach ( $this->alerts as $alert ) {
			if ( "warning" === $alert['type'] ) {
				$alert_list .= "<div class=\"notice notice-warning \"><p><strong>".__('Warning!', 'quiz-master-next')." </strong>".$alert["message"]."</p></div>";
			}
		}
		echo apply_filters( 'qsm_warning_messages', $alert_list );
	}
}

